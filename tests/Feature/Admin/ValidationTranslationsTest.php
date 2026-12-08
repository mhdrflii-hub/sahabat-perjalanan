<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;

class ValidationTranslationsTest extends TestCase
{
    public function test_indonesian_catalog_covers_every_framework_validation_rule(): void
    {
        $frameworkMessages = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $indonesianMessages = require lang_path('id/validation.php');
        unset($frameworkMessages['custom'], $frameworkMessages['attributes']);

        $this->assertSame([], $this->missingTranslationKeys($frameworkMessages, $indonesianMessages));
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  array<string, mixed>  $translated
     * @return list<string>
     */
    private function missingTranslationKeys(array $source, array $translated, string $prefix = ''): array
    {
        $missing = [];

        foreach ($source as $key => $value) {
            $path = $prefix === '' ? $key : $prefix.'.'.$key;

            if (! array_key_exists($key, $translated)) {
                $missing[] = $path;

                continue;
            }

            if (is_array($value)) {
                if (! is_array($translated[$key])) {
                    $missing[] = $path;

                    continue;
                }

                $missing = [...$missing, ...$this->missingTranslationKeys($value, $translated[$key], $path)];

                continue;
            }

            if (! is_string($translated[$key]) || $translated[$key] === '') {
                $missing[] = $path;
            }
        }

        return $missing;
    }
}
