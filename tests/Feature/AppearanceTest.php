<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    #[DataProvider('appearanceCookies')]
    public function test_only_the_dark_choice_renders_the_dark_theme(?string $appearance, string $expectedClass): void
    {
        if ($appearance !== null) {
            $this->withUnencryptedCookie('appearance', $appearance);
        }

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<html lang="'.str_replace('_', '-', app()->getLocale()).'" class="'.$expectedClass.'">', false);
    }

    /**
     * @return array<string, array{?string, string}>
     */
    public static function appearanceCookies(): array
    {
        return [
            'no preference' => [null, ''],
            'system' => ['system', ''],
            'light' => ['light', ''],
            'dark' => ['dark', 'dark'],
        ];
    }
}
