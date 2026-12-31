<?php

namespace App\Services;

/**
 * DURG-CMS 3.3: the differences between two normalised configurations (ConfigNormalizer).
 *
 * Entries are matched by uuid, then by their own key (name, uid, refid, interface), then by equal content, so an entry
 * that only received a uuid is not a difference.
 *
 * Not a difference: an entry that a model writes as empty or 0 on the next save although it was missing before (or the
 * reverse). The names enabled and enable are the exception: missing means "on" for many models, so it is reported.
 */
class ConfigSemanticDiff
{
    /** @return list<array{section: string, type: string, list: string, label: string, fields: list<array{0: string, 1: ?string, 2: ?string}>}> */
    public function compare(array $old, array $new): array
    {
        $a = $old['items'];
        $b = $new['items'];
        $pairs = [];
        foreach (array_intersect_key($a, $b) as $id => $x) {
            $pairs[$id] = $id;
        }
        $left = array_diff_key($a, $pairs);
        $right = array_diff_key($b, $pairs);
        foreach ([fn ($i) => $i['natural'] !== '' ? $i['list'].'|'.$i['natural'] : null, fn ($i) => $i['list'].'|'.serialize($this->content($i))] as $key) {
            $index = [];
            foreach ($right as $id => $x) {
                if (($k = $key($x)) !== null) {
                    $index[$k][] = $id;
                }
            }
            foreach ($left as $id => $x) {
                if (($k = $key($x)) !== null && ! empty($index[$k])) {
                    $to = array_shift($index[$k]);
                    $pairs[$id] = $to;
                    unset($left[$id], $right[$to]);
                }
            }
        }

        $out = [];
        foreach ($pairs as $ia => $ib) {
            if ($f = $this->fields($a[$ia], $b[$ib])) {
                $out[] = $this->change('changed', $b[$ib], $f);
            }
        }
        foreach ($left as $x) {
            if ($f = $this->fields($x, ['fields' => []] + $x)) {
                $out[] = $this->change($x['settings'] ? 'changed' : 'removed', $x, $f);
            } elseif (! $x['settings']) {
                $out[] = $this->change('removed', $x, []);
            }
        }
        foreach ($right as $x) {
            if ($f = $this->fields(['fields' => []] + $x, $x)) {
                $out[] = $this->change($x['settings'] ? 'changed' : 'added', $x, $f);
            } elseif (! $x['settings']) {
                $out[] = $this->change('added', $x, []);
            }
        }
        foreach ($old['order'] as $list => $ids) {
            $was = array_values(array_filter(array_map(fn ($i) => $pairs[$i] ?? null, $ids)));
            $is = array_values(array_intersect($new['order'][$list] ?? [], $was));
            if ($was !== $is) {
                $out[] = $this->change('changed', ['label' => 'order of the entries'] + $a[$ids[0]], []);
            }
        }
        usort($out, fn ($x, $y) => [$x['section'], $x['list'], $x['label'], $x['type']] <=> [$y['section'], $y['list'], $y['label'], $y['type']]);

        return $out;
    }

    /** number of changes per section */
    public static function sections(array $changes): array
    {
        $n = array_count_values(array_column($changes, 'section'));
        ksort($n);

        return $n;
    }

    /** a value for people: null = not set */
    public static function show(?string $v): string
    {
        if ($v === null) {
            return '(not set)';
        }
        if ($v === '') {
            return '(empty)';
        }
        $v = (string) preg_replace('/'.preg_quote(ConfigNormalizer::HIDDEN, '/').'[0-9a-f]{20}/', '(hidden)', $v);
        $v = str_replace("\n", ', ', $v);

        return mb_strlen($v) > 160 ? mb_substr($v, 0, 160).'... ('.mb_strlen($v).' characters)' : $v;
    }

    private function change(string $type, array $item, array $fields): array
    {
        return ['section' => $item['section'], 'type' => $type, 'list' => $item['list'], 'label' => $item['label'], 'fields' => $fields];
    }

    private function fields(array $a, array $b): array
    {
        $out = [];
        $names = array_keys($a['fields'] + $b['fields']);
        sort($names);
        foreach ($names as $n) {
            $x = $a['fields'][$n] ?? null;
            $y = $b['fields'][$n] ?? null;
            if ($x === $y || ($b['model'] && $this->filler($n, $x) && $this->filler($n, $y) && ($x === null || $y === null))) {
                continue;
            }
            $out[] = [$n, $x, $y];
        }

        return $out;
    }

    private function filler(string $name, ?string $v): bool
    {
        return $v === null || $v === '' || ($v === '0' && ! in_array(basename($name), ['enabled', 'enable'], true));
    }

    /** the fields that say something, for matching by content */
    private function content(array $item): array
    {
        $f = $item['model'] ? array_filter($item['fields'], fn ($v, $n) => ! $this->filler((string) $n, $v), ARRAY_FILTER_USE_BOTH) : $item['fields'];
        ksort($f);

        return $f;
    }
}
