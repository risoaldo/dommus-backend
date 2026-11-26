<?php

namespace Database\Seeders;

use App\Models\Lead;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\StaffMember;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Dados de homologação iguais aos do mock do front (seção 14, "Dados iniciais").
 * Senha de teste 123456. Nunca em produção.
 */
class DatabaseSeeder extends Seeder
{
    private const PASSWORD = '123456';

    private const PENDING_ID = 8;

    private const FEATURED_ID = 6;

    /** @var array<int, string> */
    private const STATUS_EXCEPTIONS = [17 => 'sold', 22 => 'reserved', 24 => 'rented'];

    /** @var array<string, string> */
    private const TYPES = ['casa' => 'house', 'apartamento' => 'apartment', 'terreno' => 'land', 'comercial' => 'commercial'];

    /**
     * Centro aproximado de cada bairro, igual ao `NEIGHBORHOOD_CENTERS` do mock (o bairro Gerência fica sem ponto).
     *
     * @var array<string, array{0: float, 1: float}>
     */
    private const NEIGHBORHOOD_CENTERS = [
        'Centro' => [-6.4013, -38.8622],
        'São José' => [-6.3958, -38.8571],
        'Cidade Nova' => [-6.4089, -38.8545],
        'Nova Icó' => [-6.4121, -38.8688],
        'São Sebastião' => [-6.3962, -38.8684],
        'Malhada da Areia' => [-6.388, -38.875],
        'Distrito Industrial' => [-6.418, -38.848],
        'Lima Campos' => [-6.383, -38.956],
    ];

    /** Imóvel sem ponto no mapa (página sem mapa). */
    private const NO_LOCATION_ID = 26;

    /** A particular do seed (maria@dommus.com) mostra só a região. */
    private const APPROXIMATE_LOCATION_ADVERTISER_ID = 5;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('O seed de homologação não roda em produção.');
        }

        /** @var array{advertisers: list<array<string, mixed>>, properties: list<array<string, mixed>>, leads: list<array<string, mixed>>} $mock */
        $mock = json_decode(file_get_contents(database_path('seeders/data/mock.json')), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($mock) {
            $this->seedUsers($mock['advertisers']);
            $this->seedProperties($mock['properties']);
            $this->seedViews();
            $this->seedLeads($mock['leads']);
        });
    }

    /**
     * @param  list<array<string, mixed>>  $advertisers
     */
    private function seedUsers(array $advertisers): void
    {
        $password = Hash::make(self::PASSWORD);

        foreach ($advertisers as $advertiser) {
            $accountType = in_array($advertiser['type'], User::ACCOUNT_TYPES, true) ? $advertiser['type'] : null;
            $createdAt = Carbon::parse($advertiser['createdAt'].' 12:00:00');

            $user = new User;
            $user->forceFill([
                'id' => (int) $advertiser['id'],
                'name' => $advertiser['name'],
                'email' => $advertiser['email'],
                'password' => $password,
                'phone' => $advertiser['phone'],
                'username' => Str::slug($advertiser['name']),
                'account_type' => $accountType,
                'creci' => in_array($accountType, User::CRECI_ACCOUNT_TYPES, true) ? ($advertiser['creci'] ?? null) : null,
                'bio' => $advertiser['bio'] ?? null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ])->save();
        }

        $admin = new User;
        $admin->forceFill([
            'id' => count($advertisers) + 1,
            'name' => 'Equipe Dommus',
            'email' => 'admin@dommus.com',
            'password' => $password,
            'username' => 'equipe-dommus',
            'account_type' => null,
            'created_at' => Carbon::parse('2018-01-01 12:00:00'),
            'updated_at' => Carbon::parse('2018-01-01 12:00:00'),
        ])->save();

        StaffMember::create([
            'user_id' => $admin->id,
            'full_name' => 'Equipe Dommus',
            'role' => 'admin',
            'is_active' => true,
            'started_at' => '2018-01-01',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $properties
     */
    private function seedProperties(array $properties): void
    {
        foreach ($properties as $item) {
            $id = (int) $item['id'];
            $createdAt = Carbon::parse($item['createdAt'].' 12:00:00');
            [$street, $number] = array_pad(array_map('trim', explode(',', $item['address'], 2)), 2, null);
            $isPending = $id === self::PENDING_ID;
            $isMcmv = (bool) ($item['acceptsMCMV'] ?? false) && $item['transactionType'] === 'venda';
            [$latitude, $longitude] = $this->seedLocation($id, $item['neighborhood']) ?? [null, null];

            $property = new Property;
            $property->forceFill([
                'id' => $id,
                'user_id' => (int) $item['advertiserId'],
                'title' => $item['title'],
                'description' => $item['description'],
                'type' => self::TYPES[$item['type']] ?? 'house',
                'transaction_type' => $item['transactionType'] === 'venda' ? 'sale' : 'rent',
                'price' => $item['price'],
                'area' => $item['area'],
                'bedrooms' => $item['bedrooms'] ?? 0,
                'bathrooms' => $item['bathrooms'] ?? 0,
                'parking_spaces' => 0,
                'street' => $street,
                'number' => $number,
                'neighborhood' => Property::normalizeNeighborhood($item['neighborhood']),
                'city' => $item['city'],
                'state' => $item['state'],
                'zip_code' => '63430-000',
                'latitude' => $latitude,
                'longitude' => $longitude,
                'show_exact_location' => (int) $item['advertiserId'] !== self::APPROXIMATE_LOCATION_ADVERTISER_ID,
                'features' => $item['features'] ?? [],
                'status' => self::STATUS_EXCEPTIONS[$id] ?? 'available',
                'is_active' => true,
                'moderation_status' => $isPending ? 'pending' : 'approved',
                'moderated_at' => $isPending ? null : $createdAt,
                'is_featured' => $id === self::FEATURED_ID,
                'featured_at' => $id === self::FEATURED_ID ? $createdAt : null,
                'accepts_financing' => $isMcmv,
                'mcmv_track' => $isMcmv ? ($item['mcmvInfo']['track'] ?? null) : null,
                'mcmv_down_payment' => $isMcmv ? ($item['mcmvInfo']['downPayment'] ?? null) : null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ])->save();

            foreach ($item['images'] as $order => $url) {
                PropertyImage::create([
                    'property_id' => $id,
                    'path' => $url,
                    'is_primary' => $order === 0,
                    'order' => $order,
                ]);
            }
        }
    }

    /**
     * Ponto perto do centro do bairro, espalhado em até ~250 m, com a mesma conta do `seedLocation` do mock.
     *
     * @return array{0: float, 1: float}|null [latitude, longitude]
     */
    private function seedLocation(int $id, string $neighborhood): ?array
    {
        $center = self::NEIGHBORHOOD_CENTERS[$neighborhood] ?? null;

        if ($center === null || $id === self::NO_LOCATION_ID) {
            return null;
        }

        $jitter = fn (int $n): float => ((($n * 9301 + 49297) % 233280) / 233280 - 0.5) * 0.0045;

        return [round($center[0] + $jitter($id), 6), round($center[1] + $jitter($id * 7 + 3), 6)];
    }

    /**
     * Histórico dos últimos 30 dias, com a mesma fórmula do mock (o painel já nasce com números).
     */
    private function seedViews(): void
    {
        $today = now(config('dommus.metrics_timezone'))->startOfDay();

        Property::where('moderation_status', 'approved')->get(['id'])->each(function (Property $property) use ($today) {
            $rows = [];
            $total = 0;

            for ($day = 0; $day < 30; $day++) {
                $count = ($property->id * 7 + $day * 13) % 9;

                if ($count === 0) {
                    continue;
                }

                $rows[] = ['property_id' => $property->id, 'date' => $today->copy()->subDays($day)->toDateString(), 'views' => $count];
                $total += $count;
            }

            DB::table('property_views_daily')->insert($rows);
            Property::whereKey($property->id)->toBase()->update(['views' => $total + $property->id * 11]);
        });
    }

    /**
     * @param  list<array<string, mixed>>  $leads
     */
    private function seedLeads(array $leads): void
    {
        foreach ($leads as $item) {
            $lead = new Lead;
            $lead->forceFill([
                ...collect($item)->only([
                    'id', 'property_id', 'advertiser_id', 'source', 'name', 'phone', 'is_mcmv', 'monthly_income',
                    'income_type', 'has_fgts', 'owns_property', 'down_payment', 'timeframe', 'message',
                    'simulated_track', 'simulated_installment', 'consent_text', 'consent_version', 'status', 'notes',
                ])->all(),
                'consented_at' => Carbon::parse($item['consented_at']),
                'created_at' => Carbon::parse($item['created_at']),
                'updated_at' => Carbon::parse($item['updated_at']),
            ])->save();
        }
    }
}
