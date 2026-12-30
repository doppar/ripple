<?php

namespace Doppar\Ripple\VDom;

final class Node
{
    /**
     * Create a new virtual DOM node.
     *
     * @param string $type
     * @param array<string, string|bool|null> $attrs
     * @param list<self> $children
     * @param ?string $text
     * @param ?string $key
     */
    public function __construct(
        public readonly string $type,
        public array $attrs = [],
        public array $children = [],
        public ?string $text = null,
        public ?string $key = null,
    ) {
    }

    /**
     * Determine if the node is a text node.
     *
     * @return bool
     */
    public function isText(): bool
    {
        return $this->type === '#text';
    }

    /**
     * Determine if the node is an element node.
     *
     * @return bool
     */
    public function isElement(): bool
    {
        return ! $this->isText();
    }

    /**
     * Determine if the node is the root of a mounted component.
     *
     * @return bool
     */
    public function isComponent(): bool
    {
        return isset($this->attrs['data-ripple-id']);
    }

    /**
     * Determine if both nodes are roots of the same component.
     *
     * @param self $node
     * @return bool
     */
    public function isSameComponent(self $node): bool
    {
        return $this->isComponent()
            && $node->isComponent()
            && $this->key === $node->key
            && ($this->attrs['data-ripple-name'] ?? null) === ($node->attrs['data-ripple-name'] ?? null);
    }

    /**
     * Copy the tree with every nested component reduced to its name and key.
     *
     * @return self
     */
    public function withoutComponentContents(): self
    {
        if ($this->isComponent()) {
            return new self($this->type, ['data-ripple-name' => $this->attrs['data-ripple-name'] ?? null], key: $this->key);
        }

        $children = array_map(static fn (self $child) => $child->withoutComponentContents(), $this->children);

        return new self($this->type, $this->attrs, $children, $this->text, $this->key);
    }
}
