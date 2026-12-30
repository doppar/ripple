<?php

namespace Doppar\Ripple\Tests\Feature;

use Doppar\Ripple\ComponentManager;
use Doppar\Ripple\State\StateSigner;
use Doppar\Ripple\Tests\Fixtures\ListingComponent;
use Doppar\Ripple\Tests\Fixtures\ParentComponent;
use Doppar\Ripple\Tests\Support\AppHarness;
use Doppar\Ripple\Tests\Support\Browser;
use Doppar\Ripple\Tests\TestCase;
use Phaseolies\Cache\CacheStore;
use Phaseolies\DI\Container;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class DisplayedMarkupTest extends TestCase
{
    private ComponentManager $manager;

    protected function setUp(): void
    {
        parent::setUp();

        ListingComponent::$rows = ['apple', 'pear'];
        ListingComponent::$renders = 0;
        $this->manager = new ComponentManager(signer: new StateSigner('browser-key'));
    }

    public function test_markup_that_depends_on_a_plainly_bound_field_is_patched_by_an_action(): void
    {
        $browser = (new Browser($this->manager, ListingComponent::class))->call('refresh', bound: ['search' => 'pear']);

        $this->assertStringContainsString('Results for pear', $browser->html());
        $this->assertStringNotContainsString('apple', $browser->html());
    }

    public function test_rows_changed_by_someone_else_reach_the_page_with_the_next_action(): void
    {
        $browser = new Browser($this->manager, ListingComponent::class);
        ListingComponent::$rows = ['fig', 'apple', 'kiwi'];
        $browser->call('refresh');

        $this->assertStringContainsString('<ul><li>fig</li><li>apple</li><li>kiwi</li></ul>', $browser->html());

        ListingComponent::$rows = ['kiwi'];
        $browser->call('add', ['plum']);

        $this->assertStringContainsString('<ul><li>kiwi</li><li>plum</li></ul>', $browser->html());
    }

    public function test_a_child_component_is_left_alone_by_its_parent(): void
    {
        $browser = new Browser($this->manager, ParentComponent::class);
        $child = $browser->dom->children[1]->children[0]->attrs;

        $browser->call('increment')->call('increment');

        $this->assertStringContainsString('Parent 2', $browser->html());
        $this->assertSame($child, $browser->dom->children[1]->children[0]->attrs);
    }

    public function test_a_child_component_can_be_removed_and_mounted_again(): void
    {
        $browser = (new Browser($this->manager, ParentComponent::class))->call('toggle');
        $this->assertStringNotContainsString('data-ripple-id', $browser->html());

        $browser->call('toggle');
        $this->assertStringContainsString('data-ripple-id', $browser->html());
    }

    public function test_an_action_renders_once_when_the_shown_markup_is_stored(): void
    {
        $this->withCache(function (): void {
            $browser = (new Browser($this->manager, ListingComponent::class))->call('refresh');
            ListingComponent::$renders = 0;

            $browser->call('add', ['fig'])->type('search', 'fig')->call('refresh', bound: ['search' => 'pear']);

            $this->assertSame(3, ListingComponent::$renders);
            $this->assertStringContainsString('<ul><li>pear</li></ul>', $browser->html());
        });
    }

    public function test_only_the_latest_markup_stays_stored(): void
    {
        $this->withCache(function (ArrayAdapter $adapter): void {
            (new Browser($this->manager, ListingComponent::class))->call('add', ['fig'])->call('add', ['kiwi'])->call('refresh');

            $this->assertCount(1, $adapter->getValues());
        });
    }

    public function test_the_page_stays_right_when_the_stored_markup_is_lost(): void
    {
        $this->withCache(function (ArrayAdapter $adapter): void {
            $browser = (new Browser($this->manager, ListingComponent::class))->call('add', ['fig']);
            $adapter->clear();
            ListingComponent::$rows = ['plum', 'apple'];

            $this->assertStringContainsString('<ul><li>plum</li><li>apple</li></ul>', $browser->call('refresh')->html());
        });
    }

    public function test_nothing_is_stored_when_snapshots_are_off(): void
    {
        $this->setRippleConfig('ripple.performance.snapshots', false);

        $this->withCache(function (ArrayAdapter $adapter): void {
            $browser = (new Browser($this->manager, ListingComponent::class))->call('add', ['fig'])->call('add', ['kiwi']);

            $this->assertSame([], $adapter->getValues());
            $this->assertStringContainsString('<li>fig</li><li>kiwi</li>', $browser->html());
        });
    }

    public function test_errors_appear_and_disappear(): void
    {
        $browser = (new Browser($this->manager, ListingComponent::class))->call('save');
        $this->assertStringNotContainsString('<em></em>', $browser->html());

        $browser->call('save', bound: ['search' => 'pear']);
        $this->assertStringContainsString('<b>1</b><em></em>', $browser->html());
    }

    public function test_a_response_without_a_version_from_an_older_page_still_works(): void
    {
        $browser = new Browser($this->manager, ListingComponent::class);
        $browser->forgetVersion();

        $this->assertStringContainsString('<li>fig</li>', $browser->call('add', ['fig'])->html());
    }

    /**
     * @param callable(ArrayAdapter): void $test
     */
    private function withCache(callable $test): void
    {
        $adapter = new ArrayAdapter();
        $container = Container::getInstance();
        $harness = new AppHarness(sys_get_temp_dir() . '/ripple-snapshots-' . bin2hex(random_bytes(4)));
        $harness->instance('cache', new CacheStore($adapter, 'test'));

        try {
            $test($adapter);
        } finally {
            $harness->destroy();
            Container::setInstance($container);
        }
    }
}
