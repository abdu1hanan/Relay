<?php

namespace Abdu1hanan\Relay\Tests\Feature;

use Abdu1hanan\Relay\Tests\TestCase;

class SettingsAndThemePreferencesTest extends TestCase
{
    public function test_user_can_save_theme_colors_general_settings_and_reset_to_default(): void
    {
        $alice = $this->createUser(['name' => 'Alice']);

        // Save custom theme colors + general preferences
        $res = $this->actingAs($alice)->postJson('/relay/settings', [
            'theme' => [
                'preset' => 'aubergine',
                'sidebar_bg' => '#3F0E40',
                'sidebar_text' => '#F8F0F9',
                'primary_color' => '#611F69',
                'accent_color' => '#CD2553',
            ],
            'general' => [
                'time_format' => '24h',
                'compact_mode' => true,
                'enter_to_send' => false,
                'show_formatting_bar' => false,
            ],
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('preferences.theme.preset', 'aubergine')
            ->assertJsonPath('preferences.theme.sidebar_bg', '#3f0e40')
            ->assertJsonPath('preferences.general.time_format', '24h')
            ->assertJsonPath('preferences.general.compact_mode', true)
            ->assertJsonPath('preferences.general.enter_to_send', false)
            ->assertJsonPath('preferences.general.show_formatting_bar', false);

        // Bootstrap hydrates persisted preferences
        $boot = $this->actingAs($alice)->getJson('/relay/bootstrap')->assertStatus(200);
        $boot->assertJsonPath('user_preferences.theme.preset', 'aubergine')
            ->assertJsonPath('user_preferences.theme.primary_color', '#611f69')
            ->assertJsonPath('user_preferences.general.time_format', '24h');

        // Invalid hex color rejected with 422
        $this->actingAs($alice)->postJson('/relay/settings', [
            'theme' => [
                'sidebar_bg' => 'not-a-hex',
            ],
        ])->assertStatus(422);

        // Reset theme preserves general preferences while removing custom theme
        $reset = $this->actingAs($alice)->postJson('/relay/settings', [
            'reset_theme' => true,
        ])->assertStatus(200);

        $this->assertArrayNotHasKey('theme', $reset->json('preferences'));
        $this->assertSame('24h', $reset->json('preferences.general.time_format'));
    }
}
