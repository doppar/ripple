<?php

namespace Doppar\Ripple\Support;

use Phaseolies\Http\Controllers\Controller;

/**
 * Odo's View::fetch($name, $data) uses extract($data, EXTR_SKIP), so a component
 * public $name is shadowed by the view-name parameter. This engine extracts the
 * data in a scope of its own, where no local variable can shadow it.
 */
final class IsolatedViewEngine extends Controller
{
    /**
     * Render a view, extracting data with overwrite so component props are not shadowed.
     *
     * @param string $name
     * @param array<string, mixed> $data
     * @return string
     */
    public function fetch($name, array $data = []): string
    {
        if (! is_string($name) || $name === '') {
            throw new \InvalidArgumentException('View name must be a non-empty string');
        }

        $cacheKey = $this->generateCacheKey($name, $data);

        if ($cacheKey !== null && isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        $this->renderStack[] = $name;

        try {
            $this->parents[] = $name;
            $this->renderWith($data);

            $result = $this->block('__current_template__', '');

            if ($cacheKey !== null) {
                self::$cache[$cacheKey] = $result;
            }

            return $result;
        } finally {
            if (! empty($this->renderStack)) {
                array_pop($this->renderStack);
            }
        }
    }

    /**
     * Render the view and the layouts it extends, where the data is the only thing in scope.
     *
     * @param array<string, mixed> $data
     * @return void
     */
    private function renderWith(array $data): void
    {
        (function (array $__viewData): void {
            extract($__viewData, EXTR_OVERWRITE);
            unset($__viewData);

            while ($this->parents !== []) {
                $this->beginBlock('__current_template__');
                require $this->prepare(array_pop($this->parents));
                $this->endBlock(true);
            }
        })($data);
    }
}
