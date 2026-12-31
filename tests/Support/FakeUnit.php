<?php

namespace Tests\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** A DURG-FW unit in memory: keeps a configuration and answers the alias, rule, NAT and backup API like the real one */
class FakeUnit
{
    private const LISTS = ['alias' => '/durgfw/DurgFW/Firewall/Alias/aliases', 'filter' => '/durgfw/DurgFW/Firewall/Filter/rules', 'source_nat' => '/durgfw/DurgFW/Firewall/Filter/snatrules',
        'one_to_one' => '/durgfw/DurgFW/Firewall/Filter/onetoone', 'd_nat' => '/durgfw/nat'];

    public DOMDocument $doc;

    /** @var list<string> writes received */
    public array $writes = [];

    public ?string $refuse = null;      // part of a path that is refused

    public bool $dead = false;

    /** @var array<string, callable> extra answers: path part => fn (array) */
    public array $extra = [];

    public function __construct(string $xml)
    {
        $this->doc = new DOMDocument;
        $this->doc->preserveWhiteSpace = false;
        $this->doc->loadXML($xml);
    }

    public function xml(): string
    {
        return $this->doc->saveXML();
    }

    public function find(string $xpath): ?DOMElement
    {
        $n = (new DOMXPath($this->doc))->query($xpath)->item(0);

        return $n instanceof DOMElement ? $n : null;
    }

    public function set(string $xpath, string $value): void
    {
        $this->find($xpath)->textContent = $value;
    }

    public function answer(Request $r)
    {
        if ($this->dead) {
            throw new ConnectionException('no answer');
        }
        $path = (string) parse_url($r->url(), PHP_URL_PATH);
        foreach ($this->extra as $part => $fn) {
            if (str_contains($path, $part)) {
                return Http::response($fn($r->method() === 'GET' ? [] : $r->data()));
            }
        }
        if (str_ends_with($path, '/backup/download/this')) {
            return Http::response($this->xml());
        }
        if (preg_match('#/api/firewall/(\w+)/(search|get)(?:Rule|Item)#', $path, $m)) {
            $rows = [];
            foreach ($this->find(self::LISTS[$m[1]])?->childNodes ?? [] as $n) {
                if ($n instanceof DOMElement && $n->hasAttribute('uuid')) {
                    $row = ['uuid' => $n->getAttribute('uuid'), 'prio_group' => '400'];
                    foreach ($n->childNodes as $c) {
                        $row[$c->nodeName] = $c->textContent;
                    }
                    $rows[] = $row;
                }
            }
            $row = collect($rows)->firstWhere('uuid', basename($path));

            return Http::response($m[2] === 'search' ? ['rows' => $rows, 'total' => count($rows)] : [($m[1] === 'alias' ? 'alias' : 'rule') => $row ?? []]);
        }
        if (! preg_match('#/api/firewall/(\w+)/(\w+)(?:/([\w-]+))?(?:/([01]))?$#', $path, $m)) {
            return Http::response(['status' => 'ok']);
        }
        $this->writes[] = $m[1].'/'.$m[2];
        if ($this->refuse && str_contains($path, $this->refuse)) {
            return Http::response(['result' => 'failed', 'validations' => ['rule.source_net' => 'not a valid address']]);
        }
        if (in_array($m[2], ['apply', 'reconfigure'], true)) {
            return Http::response(['status' => $m[2] === 'apply' ? "OK\n\n" : 'ok']);
        }
        if ($m[1] === 'source_nat' && $m[2] === 'set') {
            $this->set('/durgfw/nat/outbound/mode', $r->data()['filter']['general']['snat_mode']);

            return Http::response(['result' => 'saved']);
        }
        $list = $this->find(self::LISTS[$m[1]]);
        $node = $this->find(self::LISTS[$m[1]]."/*[@uuid='".($m[3] ?? '')."']");
        if (str_starts_with($m[2], 'del')) {
            $node?->parentNode->removeChild($node);

            return Http::response(['result' => $node ? 'deleted' : 'not found']);
        }
        if (! $node) {
            $node = $this->doc->createElement($m[1] === 'alias' ? 'alias' : 'rule');
            $node->setAttribute('uuid', $m[3]);
            $list->appendChild($node);
        }
        $this->put($node, $r->data()[$m[1] === 'alias' ? 'alias' : 'rule'] ?? []);

        return Http::response(['result' => 'saved']);
    }

    private function put(DOMElement $e, array $values): void
    {
        foreach ($values as $k => $v) {
            $c = null;
            foreach ($e->childNodes as $n) {
                $c = $n->nodeName === $k ? $n : $c;
            }
            $c ??= $e->appendChild($this->doc->createElement($k));
            is_array($v) ? $this->put($c, $v) : $c->textContent = (string) $v;
        }
    }
}
