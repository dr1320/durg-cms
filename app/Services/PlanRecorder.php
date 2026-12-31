<?php

namespace App\Services;

use App\Models\Firewall;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * DURG-CMS 3.3: while it is active (middleware PlanChanges), writes to aliases, filter rules and NAT are recorded
 * instead of sent. The pages and the bulk forms keep their code: DurgFwApiService::request() asks here first.
 *
 * New entries get their id here. The unit creates an entry when "set" gets an unknown id, so a plan always names the
 * exact entries, never a position in a list, and sending one twice gives the same result.
 */
class PlanRecorder
{
    /** API controller => [list in the configuration, key of the posted data, field that switches the entry, value that means on] */
    public const KINDS = [
        'alias' => ['DurgFW/Firewall/Alias/aliases/alias', 'alias', 'enabled', '1'],
        'filter' => ['DurgFW/Firewall/Filter/rules/rule', 'rule', 'enabled', '1'],
        'source_nat' => ['DurgFW/Firewall/Filter/snatrules/rule', 'rule', 'enabled', '1'],
        'one_to_one' => ['DurgFW/Firewall/Filter/onetoone/rule', 'rule', 'enabled', '1'],
        'd_nat' => ['nat/rule', 'rule', 'disabled', '0'],
    ];

    private bool $active = false;

    /** @var array<int, list<array{kind: string, op: string, uuid: string, fields: array<string, string>}>> */
    private array $ops = [];

    /** @var array<int, bool> */
    private array $dirty = [];

    public function start(): void
    {
        $this->active = true;
        $this->ops = $this->dirty = [];
    }

    /** @return array<int, list<array>> operations per firewall */
    public function stop(): array
    {
        $this->active = false;

        return $this->ops;
    }

    /** the "apply changes" mark of the units before the page set it: nothing was changed yet */
    public function dirtyBefore(): array
    {
        return $this->dirty;
    }

    /** null: not a write, send it; otherwise the answer the unit would give */
    public function intercept(Firewall $fw, string $method, string $endpoint, array $data): ?array
    {
        if (! $this->active || $method === 'GET') {
            return null;
        }
        $path = trim((string) parse_url($endpoint, PHP_URL_PATH), '/');
        if (preg_match('#/(search|get|list|query)[A-Za-z_]*(/|$)#i', $path)) {
            return null;
        }
        $this->dirty[$fw->id] ??= (bool) $fw->getOriginal('is_dirty');
        if (preg_match('#^api/firewall/(alias|filter|d_nat|source_nat|one_to_one)/(apply|reconfigure)$#', $path)) {
            return ['status' => 'ok'];
        }
        if ($path === 'api/firewall/source_nat/set') {
            $mode = (string) ($data['filter']['general']['snat_mode'] ?? '');
            if (! in_array($mode, ['automatic', 'hybrid', 'advanced', 'disabled'], true)) {
                throw new RuntimeException('unknown outbound NAT mode');
            }
            $this->ops[$fw->id][] = ['kind' => 'snat_mode', 'op' => 'set', 'uuid' => '', 'fields' => ['mode' => $mode]];

            return ['result' => 'saved'];
        }
        if (! preg_match('#^api/firewall/(alias|filter|d_nat|source_nat|one_to_one)/(add|set|del|toggle)(?:Item|Rule)(?:/([^/]+))?(?:/([01]))?$#', $path, $m)) {
            throw new RuntimeException('this change cannot be part of a plan: '.$path);
        }
        [, $kind, $op] = $m;
        $uuid = $m[3] ?? '';
        if ($op === 'add') {
            $uuid = (string) Str::uuid();
        } elseif (! Str::isUuid($uuid)) {
            throw new RuntimeException('the entry has no valid id; reload the list and try again');
        }
        $fields = [];
        if ($op === 'add' || $op === 'set') {
            $this->flatten($data[self::KINDS[$kind][1]] ?? [], '', $fields);
            if (! $fields) {
                throw new RuntimeException('the change is empty');
            }
        } elseif ($op === 'toggle' && isset($m[4])) {
            $fields = ['to' => $m[4]];
        }
        $uuid = strtolower($uuid);
        foreach ($op === 'del' ? $this->ops[$fw->id] ?? [] : [] as $o) {
            if ($o['op'] === 'del' && $o['kind'] === $kind && $o['uuid'] === $uuid) {
                return ['result' => 'deleted', 'uuid' => $uuid];     // a port forward page deletes the linked rule twice
            }
        }
        $this->ops[$fw->id][] = ['kind' => $kind, 'op' => $op, 'uuid' => $uuid, 'fields' => $fields];

        return ['result' => $op === 'del' ? 'deleted' : 'saved', 'uuid' => $uuid];
    }

    private function flatten(array $a, string $prefix, array &$out): void
    {
        foreach ($a as $k => $v) {
            if (is_array($v)) {
                $this->flatten($v, $prefix.$k.'/', $out);
            } else {
                $out[$prefix.$k] = str_replace("\r\n", "\n", trim((string) $v));
            }
        }
    }
}
