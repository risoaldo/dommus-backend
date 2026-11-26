<?php

namespace Tests\Feature;

use Tests\TestCase;

class CorsTest extends TestCase
{
    private const ORIGINS = ['https://dommus.example', 'http://localhost:5173', 'http://localhost:4173'];

    private function preflight(string $origin)
    {
        return $this->call('OPTIONS', '/api/properties', server: [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
        ]);
    }

    public function test_listed_origin_is_allowed(): void
    {
        config(['cors.allowed_origins' => self::ORIGINS, 'cors.allowed_origins_patterns' => []]);

        $this->preflight('http://localhost:5173')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
    }

    public function test_pattern_allows_dev_origins_and_nothing_else(): void
    {
        config([
            'cors.allowed_origins' => self::ORIGINS,
            'cors.allowed_origins_patterns' => ['#^http://(localhost|127\.0\.0\.1|192\.168\.\d+\.\d+|10\.\d+\.\d+\.\d+)(:\d+)?$#'],
        ]);

        foreach (['http://127.0.0.1:5173', 'http://192.168.0.10:5173', 'http://localhost:5174'] as $origin) {
            $this->preflight($origin)->assertHeader('Access-Control-Allow-Origin', $origin);
        }

        foreach (['https://evil.example', 'http://192.168.0.10.evil.example'] as $origin) {
            $this->preflight($origin)->assertHeaderMissing('Access-Control-Allow-Origin');
        }
    }

    public function test_without_pattern_other_origins_are_blocked(): void
    {
        config(['cors.allowed_origins' => self::ORIGINS, 'cors.allowed_origins_patterns' => []]);

        $this->preflight('http://127.0.0.1:5173')->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
