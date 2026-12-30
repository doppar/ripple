<?php

namespace Doppar\Ripple\Tests\Fixtures;

use Doppar\Ripple\Attributes\Invokable;
use Doppar\Ripple\Component;

final class ListingComponent extends Component
{
    /** @var list<string> */
    public static array $rows = [];

    public static int $renders = 0;

    public string $search = '';

    public int $saved = 0;

    protected function rules(): array
    {
        return ['search' => 'required'];
    }

    #[Invokable]
    public function refresh(): void
    {
    }

    #[Invokable]
    public function save(): void
    {
        $this->validate();
        $this->saved++;
    }

    #[Invokable]
    public function add(string $row): void
    {
        self::$rows[] = $row;
    }

    public function render(): string
    {
        self::$renders++;

        $items = '';
        foreach (self::$rows as $row) {
            if ($this->search === '' || str_contains($row, $this->search)) {
                $items .= '<li>' . $row . '</li>';
            }
        }

        $error = $this->getErrorBag()['search'][0] ?? '';

        return '<div><p>Results for ' . $this->search . '</p><ul>' . $items . '</ul>'
            . '<input ripple:bind="search"><b>' . $this->saved . '</b><em>' . $error . '</em></div>';
    }
}
