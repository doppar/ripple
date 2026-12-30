<?php

namespace Doppar\Ripple\Tests\Fixtures;

use Doppar\Ripple\Attributes\Computed;
use Doppar\Ripple\Attributes\Invokable;
use Doppar\Ripple\Attributes\Locked;
use Doppar\Ripple\Component;

final class NestedFormComponent extends Component
{
    /** @var array<array-key, mixed> */
    public array $form = [
        'title' => '',
        'price' => 5,
        'rate' => 1.5,
        'active' => false,
        'category_id' => null,
        'password' => '',
        'address' => ['city' => ''],
    ];

    /** @var array<int, string> */
    public array $rows = [10 => 'ten', 2 => 'two'];

    /** @var array<string, mixed> */
    #[Locked]
    public array $record = ['id' => 7];

    /** @var array<string, mixed> */
    #[Computed]
    public array $options = ['a' => 1];

    public string $name = 'plain';

    /** @var array<string, mixed> */
    public array $saved = [];

    /** @var array<string, string> */
    public static array $messages = [];

    /** @var list<string> */
    public static array $hooks = [];

    /**
     * @return array<string, string>
     */
    protected function rules(): array
    {
        return [
            'form.title' => 'required|min:3',
            'form.password' => 'null|min:3|confirmed',
            'form.address.city' => 'required',
        ];
    }

    protected function messages(): array
    {
        return self::$messages;
    }

    public function updating(string $property, mixed $value): void
    {
        self::$hooks[] = "updating {$property}";
    }

    public function updated(string $property): void
    {
        self::$hooks[] = "updated {$property}";
    }

    #[Invokable]
    public function save(): void
    {
        $this->saved = $this->validate();
    }

    #[Invokable]
    public function touch(): void
    {
    }

    public function render(): string
    {
        return '<div><h1>' . htmlspecialchars((string) ($this->form['title'] ?? '')) . '</h1><i>'
            . implode('|', array_map(static fn (array $list) => $list[0], $this->getErrorBag())) . '</i></div>';
    }
}
