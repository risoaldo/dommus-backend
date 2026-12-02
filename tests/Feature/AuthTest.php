<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function registration(array $overrides = []): array
    {
        return [
            'name' => 'Ana Paula Corretora',
            'email' => 'AnaPaula@Exemplo.com',
            'password' => 'segredo123',
            'password_confirmation' => 'segredo123',
            'phone' => '(88) 99944-0055',
            'account_type' => 'corretor',
            'creci' => 'CE 23456-F',
            ...$overrides,
        ];
    }

    #[Test]
    public function register_creates_user_with_generated_username_and_returns_token(): void
    {
        $response = $this->postJson('/api/register', $this->registration(['is_admin' => true, 'username' => 'hacker']))
            ->assertCreated()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.username', 'ana-paula-corretora')
            ->assertJsonPath('user.email', 'anapaula@exemplo.com')
            ->assertJsonPath('user.phone', '88999440055')
            ->assertJsonPath('user.is_admin', false)
            ->assertJsonMissingPath('user.password');

        $this->assertCount(3, explode('.', $response->json('token')));
        $this->assertStringStartsWith('drt_', $response->json('refresh_token'));
        $this->withToken($response->json('token'))->getJson('/api/user')->assertOk();
    }

    #[Test]
    public function username_gets_a_suffix_when_taken_and_ignores_accents(): void
    {
        User::factory()->create(['username' => 'imobiliaria-lar-feliz']);

        $this->postJson('/api/register', $this->registration([
            'name' => 'Imobiliária Lar Feliz',
            'account_type' => 'imobiliaria',
            'creci' => 'CE 1234-J',
        ]))->assertCreated()->assertJsonPath('user.username', 'imobiliaria-lar-feliz-2');
    }

    #[Test]
    public function creci_is_required_for_brokers_and_dropped_for_other_types(): void
    {
        // São 4 cadastros seguidos; o limite de 3 por minuto tem teste próprio
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->postJson('/api/register', $this->registration(['creci' => null]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Informe o CRECI.');

        // O estado do conselho faz parte do CRECI
        $this->postJson('/api/register', $this->registration(['creci' => '23456-F']))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Informe um CRECI válido (ex: CE 12345-F).');
        $this->postJson('/api/register', $this->registration(['creci' => 'XX 23456-F']))
            ->assertUnprocessable();

        $this->postJson('/api/register', $this->registration(['account_type' => 'particular', 'creci' => '999']))
            ->assertCreated()
            ->assertJsonPath('user.creci', null);
    }

    #[Test]
    public function duplicate_email_is_rejected_case_insensitively(): void
    {
        User::factory()->create(['email' => 'anapaula@exemplo.com']);

        $this->postJson('/api/register', $this->registration())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Este e-mail já está em uso.');
    }

    #[Test]
    public function wrong_password_is_422_not_401(): void
    {
        User::factory()->create(['email' => 'joao@dommus.com']);

        $this->postJson('/api/login', ['email' => 'joao@dommus.com', 'password' => 'errada'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'E-mail ou senha incorretos.');

        $this->postJson('/api/login', ['email' => 'ninguem@dommus.com', 'password' => 'errada'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'E-mail ou senha incorretos.');
    }

    #[Test]
    public function login_returns_is_admin_for_active_staff(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@dommus.com']);

        $this->postJson('/api/login', ['email' => 'ADMIN@dommus.com', 'password' => '123456'])
            ->assertOk()
            ->assertJsonPath('user.id', $admin->id)
            ->assertJsonPath('user.is_admin', true);
    }

    #[Test]
    public function login_is_throttled_after_five_attempts(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/login', ['email' => 'x@dommus.com', 'password' => 'errada'])->assertUnprocessable();
        }

        $this->postJson('/api/login', ['email' => 'x@dommus.com', 'password' => 'errada'])
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'Muitas tentativas. Espere um minuto e tente de novo.');
    }

    #[Test]
    public function invalid_token_is_401_on_private_routes_but_anonymous_on_public_ones(): void
    {
        $property = Property::factory()->create();
        $headers = ['Authorization' => 'Bearer 999|token-que-nao-existe'];

        $this->getJson('/api/user', $headers)
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sua sessão expirou. Entre de novo.');

        $this->getJson("/api/properties/{$property->id}", $headers)->assertOk();
        $this->postJson("/api/properties/{$property->id}/views", ['visitor_id' => 'abc'], $headers)->assertOk();
    }

    #[Test]
    public function update_account_ignores_protected_fields_and_keeps_username(): void
    {
        $user = User::factory()->corretor()->create(['username' => 'ana', 'email' => 'ana@dommus.com']);

        $this->actingAsJwt($user)
            ->putJson('/api/user', [
                'name' => 'Ana Nova',
                'phone' => '(88) 98888-7777',
                'bio' => '   ',
                'creci' => 'pb 11111-f',
                'email' => 'outro@dommus.com',
                'username' => 'outro',
                'account_type' => 'particular',
            ])
            ->assertOk()
            ->assertJsonPath('name', 'Ana Nova')
            ->assertJsonPath('phone', '88988887777')
            ->assertJsonPath('bio', null)
            ->assertJsonPath('creci', 'PB 11111-F')
            ->assertJsonPath('email', 'ana@dommus.com')
            ->assertJsonPath('username', 'ana')
            ->assertJsonPath('account_type', 'corretor');
    }

    #[Test]
    public function broker_cannot_clear_creci(): void
    {
        $user = User::factory()->corretor()->create();

        $this->actingAsJwt($user)
            ->putJson('/api/user', ['creci' => ''])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Informe o CRECI.');
    }

    #[Test]
    public function register_validates_phone_ddd_and_mobile_nine(): void
    {
        // Vários cadastros seguidos: sem o limite de 3 por minuto
        $this->withoutMiddleware(ThrottleRequests::class);

        $cases = [
            '(88) 9999-888' => 'Número incompleto. Informe o DDD e o número, ex: (88) 99999-9999.',
            '(20) 99999-8888' => 'DDD inválido.',
            '(88) 89999-8888' => 'Celular precisa começar com 9 depois do DDD.',
            '(88) 9999-8888' => 'Número incompleto. Celular tem 9 dígitos depois do DDD.',
        ];

        foreach ($cases as $phone => $message) {
            $this->postJson('/api/register', $this->registration(['phone' => $phone]))
                ->assertUnprocessable()
                ->assertJsonPath('errors.phone.0', $message);
        }

        // Fixo com DDD válido (WhatsApp Business)
        $this->postJson('/api/register', $this->registration(['phone' => '(88) 3566-1234']))
            ->assertCreated()
            ->assertJsonPath('user.phone', '8835661234');
    }

    #[Test]
    public function update_account_validates_phone_and_does_not_allow_clearing_it(): void
    {
        $user = User::factory()->corretor()->create();

        $this->actingAsJwt($user)
            ->putJson('/api/user', ['phone' => '(00) 99999-8888'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', 'DDD inválido.');

        $this->actingAsJwt($user)
            ->putJson('/api/user', ['phone' => ''])
            ->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', 'Informe o WhatsApp com DDD.');

        $this->actingAsJwt($user)->putJson('/api/user', ['name' => 'Só o nome'])->assertOk();
    }
}
