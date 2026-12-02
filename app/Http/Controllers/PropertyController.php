<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterViewRequest;
use App\Http\Requests\StorePropertyRequest;
use App\Http\Requests\UpdatePropertyRequest;
use App\Http\Resources\PropertyResource;
use App\Models\Property;
use App\Models\User;
use App\Services\FeaturedProperties;
use App\Services\PropertyService;
use App\Services\ViewCounter;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[Group('Imóveis', 'Busca pública, página do imóvel e gestão dos anúncios pelo dono.', weight: 3)]
class PropertyController extends Controller
{
    private const DEFAULT_PER_PAGE = 12;

    private const MAX_PER_PAGE = 24;

    /**
     * Buscar imóveis
     *
     * Só imóveis públicos (aprovados, visíveis, disponíveis ou reservados), mais novos primeiro.
     * A paginação vem na raiz da resposta (`current_page`, `last_page`, `per_page`, `total`). Filtro com valor desconhecido devolve lista vazia, nunca `422`.
     *
     * @unauthenticated
     */
    #[QueryParameter('type', 'Tipo do imóvel.', type: 'string', example: 'house')]
    #[QueryParameter('transaction_type', 'Transação. `sale` e `rent` também trazem os de `both`.', type: 'string', example: 'sale')]
    #[QueryParameter('neighborhood', 'Bairro, por igualdade (o valor é normalizado: "centro" vira "Centro").', type: 'string', example: 'Centro')]
    #[QueryParameter('accepts_financing', 'Com `1`, só imóveis que aceitam Minha Casa Minha Vida.', type: 'string', example: '1')]
    #[QueryParameter('advertiser_type', 'Tipo de conta do anunciante. `particular` = "Direto com o proprietário".', type: 'string', example: 'particular')]
    #[QueryParameter('min_price', 'Preço mínimo.', type: 'number', example: 100000)]
    #[QueryParameter('max_price', 'Preço máximo.', type: 'number', example: 300000)]
    #[QueryParameter('bedrooms', 'Quartos, no mínimo.', type: 'integer', example: 2)]
    #[QueryParameter('q', 'Busca por texto no título, bairro e descrição.', type: 'string')]
    #[QueryParameter('page', 'Página, a partir de 1.', type: 'integer', default: 1)]
    #[QueryParameter('per_page', 'Itens por página, até 24.', type: 'integer', default: 12)]
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        $perPage = $perPage > 0 ? min($perPage, self::MAX_PER_PAGE) : self::DEFAULT_PER_PAGE;

        $query = Property::public()->with(['images', 'user']);

        // Filtro de texto mandado como lista (?type[]=...) é valor desconhecido: lista vazia, nunca 500
        $textFilters = ['type', 'transaction_type', 'neighborhood', 'advertiser_type', 'q'];

        if (collect($textFilters)->contains(fn (string $filter) => $request->query->has($filter) && ! is_string($request->query($filter)))) {
            $query->whereIn('id', []);
        }

        if (is_string($type = $request->query('type')) && $type !== '') {
            $query->where('type', $type);
        }

        if (is_string($transactionType = $request->query('transaction_type')) && $transactionType !== '') {
            $query->where(function (Builder $query) use ($transactionType) {
                $query->where('transaction_type', $transactionType);

                if (in_array($transactionType, ['sale', 'rent'], true)) {
                    $query->orWhere('transaction_type', 'both');
                }
            });
        }

        if (is_string($neighborhood = $request->query('neighborhood')) && $neighborhood !== '') {
            $query->where('neighborhood', Property::normalizeNeighborhood($neighborhood));
        }

        if ($request->boolean('accepts_financing')) {
            $query->where('accepts_financing', true);
        }

        if (is_string($advertiserType = $request->query('advertiser_type')) && $advertiserType !== '') {
            $query->whereHas('user', fn (Builder $user) => $user->where('account_type', $advertiserType));
        }

        if (is_numeric($request->query('min_price'))) {
            $query->where('price', '>=', $request->query('min_price'));
        }

        if (is_numeric($request->query('max_price'))) {
            $query->where('price', '<=', $request->query('max_price'));
        }

        if (is_numeric($request->query('bedrooms'))) {
            $query->where('bedrooms', '>=', (int) $request->query('bedrooms'));
        }

        if (is_string($request->query('q')) && trim($request->query('q')) !== '') {
            $term = '%'.addcslashes(trim($request->query('q')), '%_\\').'%';
            $query->where(fn (Builder $query) => $query
                ->where('title', 'like', $term)
                ->orWhere('neighborhood', 'like', $term)
                ->orWhere('description', 'like', $term));
        }

        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);

        return response()->json([
            'data' => PropertyResource::collection($page->getCollection()),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    /**
     * Imóveis em destaque
     *
     * Primeiro os escolhidos pela equipe, depois os de maior pontuação (fotos, descrição, recência e interesse), no máximo um por anunciante.
     * Só aprovados, visíveis e disponíveis.
     *
     * @unauthenticated
     */
    #[QueryParameter('limit', 'Quantidade, até 12.', type: 'integer', default: 3)]
    public function featured(Request $request, FeaturedProperties $featured): AnonymousResourceCollection
    {
        $limit = (int) $request->query('limit', 3);

        return PropertyResource::collection($featured->get($limit > 0 ? $limit : 3));
    }

    /**
     * Bairros com imóveis
     *
     * Bairros com imóveis públicos, do que tem mais para o que tem menos (empate: ordem alfabética).
     *
     * @response array<int, array{name: string, count: int}>
     *
     * @unauthenticated
     */
    public function neighborhoods(): JsonResponse
    {
        $rows = Property::public()
            ->select('neighborhood as name', DB::raw('count(*) as count'))
            ->groupBy('neighborhood')
            ->orderByDesc('count')
            ->orderBy('neighborhood')
            ->get()
            ->map(fn ($row) => ['name' => $row->name, 'count' => (int) $row->count]);

        return response()->json($rows);
    }

    /**
     * Ver imóvel
     *
     * Aprovado e visível abre para todos, inclusive vendido ou alugado (links antigos continuam funcionando).
     * Oculto, em análise ou reprovado só abre para o dono e para a equipe; para os demais, `404`.
     * Token inválido conta como visitante. Não soma visita: use `POST /properties/{id}/views`.
     *
     * @unauthenticated
     */
    public function show(Request $request, Property $property): PropertyResource
    {
        $viewer = $this->optionalUser($request);
        $canSeeHidden = $viewer !== null && ($viewer->id === $property->user_id || $viewer->isAdmin());

        if (! $property->isApprovedAndVisible() && ! $canSeeHidden) {
            throw new NotFoundHttpException('Imóvel não encontrado.');
        }

        return (new PropertyResource($property->load(['images', 'user'])))->withExactLocation($canSeeHidden);
    }

    /**
     * Registrar visita
     *
     * Chamado pela página do imóvel depois de carregar. Devolve `counted: false`, sem erro, para imóvel fora do ar,
     * dono, equipe, robôs e o mesmo visitante em menos de 24 horas. Limite: 60 por minuto por IP.
     *
     * @unauthenticated
     */
    public function registerView(RegisterViewRequest $request, Property $property, ViewCounter $counter): JsonResponse
    {
        $counted = $counter->register(
            $property,
            $this->optionalUser($request),
            $request->string('visitor_id'),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['counted' => $counted]);
    }

    /**
     * Anunciar imóvel
     *
     * Cria o anúncio em análise (`moderation_status = pending`), visível e disponível. As fotos vão depois em `POST /properties/{id}/images`.
     * A equipe Dommus recebe `403`. Contas `particular` com 2 anúncios em aberto recebem `422`.
     * Em aluguel, os campos MCMV são zerados; em venda com MCMV, `mcmv_track` é obrigatório.
     */
    public function store(StorePropertyRequest $request, PropertyService $service): JsonResponse
    {
        $property = $service->create($request->user(), $request->propertyData());

        return (new PropertyResource($property->load(['images', 'user'])))
            ->withExactLocation()
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Editar imóvel
     *
     * Só o dono. Todos os campos são opcionais: o painel manda só `is_active` ou só `status`, e a tela de edição manda o formulário inteiro.
     * Mudar `is_active` ou `status` nunca passa por moderação. Um anúncio reprovado volta para análise quando algum valor de conteúdo realmente muda.
     * Reabrir um vendido ou alugado respeita o limite do particular. Campos de moderação, destaque e visitas são ignorados.
     */
    public function update(UpdatePropertyRequest $request, Property $property, PropertyService $service): PropertyResource
    {
        $service->update($property, $request->propertyData());

        return (new PropertyResource($property->load(['images', 'user'])))->withExactLocation();
    }

    /**
     * Excluir imóvel
     *
     * Só o dono. Apaga o anúncio, as fotos e as métricas; os leads ficam guardados sem o imóvel.
     */
    public function destroy(Property $property): JsonResponse
    {
        Gate::authorize('delete', $property);

        $property->delete();

        return response()->json(['message' => 'Imóvel excluído com sucesso.']);
    }

    private function optionalUser(Request $request): ?User
    {
        /** @var User|null $user */
        $user = auth('jwt')->user();

        return $user?->loadMissing('staffMember');
    }
}
