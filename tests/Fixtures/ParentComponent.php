<?php

namespace Doppar\Ripple\Tests\Fixtures;

use Doppar\Ripple\Attributes\Invokable;
use Doppar\Ripple\Component;
use Doppar\Ripple\ComponentManager;
use Doppar\Ripple\State\StateSigner;

final class ParentComponent extends Component
{
    public int $count = 0;

    public bool $open = true;

    #[Invokable]
    public function increment(): void
    {
        $this->count++;
    }

    #[Invokable]
    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    public function render(): string
    {
        $manager = new ComponentManager(signer: new StateSigner('browser-key'));
        $child = $this->open ? $manager->mount(CounterComponent::class) : '';

        return '<div><h1>Parent ' . $this->count . '</h1><section>' . $child . '</section></div>';
    }
}
