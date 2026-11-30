<?php

namespace Tests\Feature;

use Tests\TestCase;

class TunnelProxyTest extends TestCase
{
    /**
     * @var array<string, string>
     */
    private const FORWARDED = [
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'shiny-words.trycloudflare.com',
        'X-Forwarded-Port' => '443',
    ];

    public function test_links_use_the_public_https_address_behind_the_tunnel(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(self::FORWARDED)
            ->get(route('login'))
            ->assertOk()
            ->assertSee('https://shiny-words.trycloudflare.com/css/auth.css', false);
    }

    public function test_forwarded_headers_from_anywhere_else_are_ignored(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeaders(self::FORWARDED)
            ->get(route('login'))
            ->assertOk()
            ->assertDontSee('shiny-words.trycloudflare.com', false);
    }
}
