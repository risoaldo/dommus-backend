<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    #[Test]
    public function docs_are_closed_outside_local_unless_enabled(): void
    {
        $this->get('/docs/api.json')->assertForbidden();

        config(['dommus.api_docs_enabled' => true]);

        $this->get('/docs/api.json')
            ->assertOk()
            ->assertJsonPath('info.title', 'Dommus API')
            ->assertJsonPath('paths./properties.get.summary', 'Buscar imóveis');
    }
}
