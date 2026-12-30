<?php

namespace Doppar\Ripple\Tests\Feature;

use Doppar\Ripple\ComponentManager;
use Doppar\Ripple\State\StateSigner;
use Doppar\Ripple\Tests\Fixtures\NestedFormComponent;
use Doppar\Ripple\Tests\Support\Browser;
use Doppar\Ripple\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class NestedBindingTest extends TestCase
{
    private ComponentManager $manager;

    protected function setUp(): void
    {
        parent::setUp();

        NestedFormComponent::$messages = [];
        NestedFormComponent::$hooks = [];
        $this->manager = new ComponentManager(signer: new StateSigner('browser-key'));
    }

    private function browser(): Browser
    {
        return new Browser($this->manager, NestedFormComponent::class);
    }

    public function test_an_action_receives_nested_values(): void
    {
        $browser = $this->browser()->call('save', bound: [
            'form.title' => 'Hello',
            'form.address.city' => 'Dhaka',
        ]);

        $this->assertSame('Hello', $browser->state()['form']['title']);
        $this->assertSame('Dhaka', $browser->state()['form']['address']['city']);
        $this->assertSame(5, $browser->state()['form']['price']);
        $this->assertStringContainsString('<h1>Hello</h1>', $browser->html());
    }

    public function test_validate_returns_only_the_nested_fields_with_rules(): void
    {
        $browser = $this->browser()->call('save', bound: [
            'form.title' => 'Hello',
            'form.is_admin' => true,
            'form.address.city' => 'Dhaka',
        ]);

        $this->assertSame(
            ['form' => ['title' => 'Hello', 'password' => '', 'address' => ['city' => 'Dhaka']]],
            $browser->state()['saved'],
        );
    }

    public function test_values_keep_the_type_they_replace(): void
    {
        $form = $this->browser()->call('touch', bound: [
            'form.price' => '12',
            'form.rate' => '2',
            'form.active' => true,
            'form.category_id' => '',
        ])->state()['form'];

        $this->assertSame(12, $form['price']);
        $this->assertSame(2.0, $form['rate']);
        $this->assertTrue($form['active']);
        $this->assertNull($form['category_id']);
    }

    public function test_a_cleared_number_becomes_null_and_a_wrong_one_is_kept_for_validation(): void
    {
        $this->assertNull($this->browser()->type('form.price', '')->state()['form']['price']);
        $this->assertSame('abc', $this->browser()->type('form.price', 'abc')->state()['form']['price']);
    }

    public function test_a_whole_number_can_become_a_decimal(): void
    {
        $browser = $this->browser()->type('form.rate', '2')->type('form.rate', '2.5');

        $this->assertSame(2.5, $browser->state()['form']['rate']);
    }

    public function test_hooks_run_with_the_path_and_only_for_changed_values(): void
    {
        $this->browser()->call('touch', bound: ['form.title' => 'New', 'form.price' => '5', 'form.category_id' => '']);

        $this->assertSame(['updating form.title', 'updated form.title'], NestedFormComponent::$hooks);
    }

    public function test_errors_use_the_path_as_key_and_the_field_as_name(): void
    {
        $browser = $this->browser()->call('save', bound: ['form.title' => 'ab']);

        $this->assertFalse($browser->response['ok']);
        $this->assertSame(['form.title', 'form.address.city'], array_keys($browser->response['e']));
        $this->assertStringContainsString('City', $browser->response['e']['form.address.city'][0]);
        $this->assertStringNotContainsString('form', strtolower($browser->response['e']['form.title'][0]));
    }

    public function test_custom_messages_are_keyed_by_path_and_rule(): void
    {
        NestedFormComponent::$messages = ['form.address.city.required' => 'Which city?'];

        $errors = $this->browser()->call('save', bound: ['form.title' => 'Hello'])->response['e'];

        $this->assertSame(['form.address.city' => ['Which city?']], $errors);
    }

    public function test_rules_read_sibling_fields(): void
    {
        $bound = ['form.title' => 'Hello', 'form.address.city' => 'Dhaka', 'form.password' => 'secret'];

        $this->assertArrayHasKey('form.password', $this->browser()->call('save', bound: $bound)->response['e']);
        $this->assertTrue($this->browser()->call('save', bound: [...$bound, 'form.password_confirmation' => 'secret'])->response['ok']);
    }

    public function test_an_update_validates_the_changed_field_and_keeps_other_errors(): void
    {
        $browser = $this->browser()->call('save')->type('form.title', 'Hello');

        $this->assertSame(['form.address.city'], array_keys($browser->response['e']));

        $browser->type('form.password', 'secret')->type('form.password_confirmation', 'secret');

        $this->assertSame(['form.address.city'], array_keys($browser->response['e']));
    }

    public function test_integer_keys_survive_the_order_javascript_gives_them(): void
    {
        $browser = $this->browser()->call('touch')->type('rows.2', 'second')->call('touch');

        $this->assertSame([2 => 'second', 10 => 'ten'], $browser->state()['rows']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function protectedPaths(): array
    {
        return [
            'locked' => ['record.id'],
            'computed' => ['options.a'],
            'not an array' => ['name.first'],
            'through a value' => ['form.title.first'],
            'empty key' => ['form.'],
            'empty middle key' => ['form..title'],
            'unknown property' => ['missing.title'],
            'internal property' => ['errorBag.title'],
        ];
    }

    #[DataProvider('protectedPaths')]
    public function test_a_protected_path_is_refused(string $path): void
    {
        $browser = $this->browser();
        $before = $browser->state();

        $this->assertSame($before, $browser->call('touch', bound: [$path => 'x'])->state());
        $this->assertSame([], NestedFormComponent::$hooks);

        $this->expectException(\InvalidArgumentException::class);
        $browser->type($path, 'x');
    }

    public function test_the_test_helper_sets_and_reads_nested_values(): void
    {
        $this->manager->test(NestedFormComponent::class)
            ->set('form.address.city', 'Dhaka')
            ->assertSet('form.address.city', 'Dhaka');
    }
}
