<?php

namespace Doppar\Ripple\Tests\Support;

use Doppar\Ripple\ComponentManager;
use Doppar\Ripple\Delta\DiffEngine;
use Doppar\Ripple\VDom\HtmlParser;
use Doppar\Ripple\VDom\Node;

/**
 * Plays the part of the browser: keeps the DOM, the state and the errors of one mounted component,
 * and changes the DOM only through the patches a response carries.
 */
final class Browser
{
    /** @var array<string, mixed> */
    public array $response = [];

    public Node $dom;

    /** @var array<string, mixed> */
    private array $root;

    /**
     * @param array<string, mixed> $params
     */
    public function __construct(private readonly ComponentManager $manager, string $component, array $params = [])
    {
        $mount = (new HtmlParser())->parse($manager->mount($component, $params));

        $this->dom = $mount->children[0];
        $this->root = [
            'i' => $mount->attrs['data-ripple-id'],
            'n' => $mount->attrs['data-ripple-name'],
            's' => $this->throughJavaScript(json_decode($mount->attrs['data-ripple-state'], true)),
            'x' => $mount->attrs['data-ripple-x'],
            'b' => $mount->attrs['data-ripple-b'] ?? null,
        ];
    }

    /**
     * @param list<mixed> $args
     * @param array<string, mixed> $bound
     */
    public function call(string $action, array $args = [], array $bound = []): self
    {
        return $this->send(['t' => 'a', 'a' => $action, 'g' => $args, 'm' => $bound]);
    }

    /**
     * @param array<string, mixed> $bound
     */
    public function type(string $property, mixed $value, array $bound = []): self
    {
        return $this->send(['t' => 'u', 'p' => $property, 'v' => $value, 'm' => $bound]);
    }

    public function html(): string
    {
        return (new DiffEngine())->toHtml($this->dom);
    }

    public function forgetVersion(): void
    {
        $this->root['b'] = null;
    }

    /**
     * @return array<string, mixed>
     */
    public function state(): array
    {
        return $this->root['s'];
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function send(array $extra): self
    {
        $this->response = $this->manager->update(array_filter([...$this->root, ...$extra], static fn ($v) => $v !== null));

        $this->dom = (new PatchApplier())->apply($this->dom, $this->response['d']);
        $this->root['s'] = $this->throughJavaScript($this->response['s']);
        $this->root['er'] = $this->response['e'] ?: null;

        foreach (['x', 'b'] as $key) {
            $this->root[$key] = $this->response[$key] ?? $this->root[$key];
        }

        return $this;
    }

    /**
     * JavaScript objects list integer keys first, in ascending order.
     */
    private function throughJavaScript(mixed $value): mixed
    {
        if (! is_array($value) || array_is_list($value)) {
            return is_array($value) ? array_map($this->throughJavaScript(...), $value) : $value;
        }

        $numbers = array_filter($value, is_int(...), ARRAY_FILTER_USE_KEY);
        ksort($numbers);

        return array_map($this->throughJavaScript(...), $numbers + $value);
    }
}
