<?php

namespace Doppar\Ripple\Tests\Unit\Support;

use Doppar\Ripple\Support\IsolatedViewEngine;
use Doppar\Ripple\Tests\Support\AppHarness;
use Phaseolies\Support\View\Factory;
use PHPUnit\Framework\TestCase;

final class IsolatedViewEngineTest extends TestCase
{
    private AppHarness $app;

    protected function setUp(): void
    {
        $this->app = new AppHarness(sys_get_temp_dir() . '/ripple-views-' . bin2hex(random_bytes(6)));
        $this->app->instance('view', new Factory());
    }

    protected function tearDown(): void
    {
        $this->app->destroy();
    }

    public function test_views_with_closures_are_rendered_every_time(): void
    {
        $view = $this->template('[[ $label($count) ]]');
        $label = static fn (int $count): string => "{$count} rows";

        $this->assertSame('1 rows', $this->render($view, ['label' => $label, 'count' => 1]));
        $this->assertSame('2 rows', $this->render($view, ['label' => $label, 'count' => 2]));
        $this->assertSame('other', $this->render($this->template('other'), ['label' => $label]));
    }

    public function test_data_may_use_any_variable_name(): void
    {
        $view = $this->template('[[ $name ]] [[ $template ]] [[ $cacheKey ]] [[ $result ]] [[ $data ]]');
        $data = ['name' => 'a', 'template' => 'b', 'cacheKey' => 'c', 'result' => 'd', 'data' => 'e'];

        $this->assertSame('a b c d e', $this->render($view, $data));
        $this->assertSame('a b c d f', $this->render($view, [...$data, 'data' => 'f']));
    }

    private function template(string $content): string
    {
        $name = 'view-' . bin2hex(random_bytes(6));
        $folder = $this->app->basePath('templates/views');
        is_dir($folder) || mkdir($folder, 0775, true);
        file_put_contents("{$folder}/{$name}.odo.php", $content);

        return $name;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function render(string $view, array $data): string
    {
        return trim((new IsolatedViewEngine())->fetch($view, $data));
    }
}
