<?php

use App\Auth\JwtGuard;
use App\Models\Lead;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->throttleApi();

        // API sem tela de login: 401 em JSON em vez de redirecionar
        $middleware->redirectGuestsTo(fn (Request $request) => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request) => $request->is('api/*') || $request->expectsJson();

        $exceptions->shouldRenderJsonWhen($isApi);

        /*
         * Mensagens em português e prontas para o usuário (seções 2 e 21.1).
         */
        $exceptions->render(function (ValidationException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            $errors = $e->errors();
            $first = collect($errors)->flatten()->first() ?? 'Dados inválidos.';

            return response()->json(['message' => $first, 'errors' => $errors], $e->status);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            // Ajuda a depurar; o front tenta o /refresh em qualquer 401 (docs/PLANO-JWT.md, seção 5.6)
            $challenge = 'Bearer error="invalid_token"';

            if ($request->attributes->get(JwtGuard::ERROR_ATTRIBUTE) === 'expired') {
                $challenge .= ', error_description="expired"';
            }

            return response()->json(['message' => 'Sua sessão expirou. Entre de novo.'], 401, ['WWW-Authenticate' => $challenge]);
        });

        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            $message = $e->getMessage();

            if ($message === '' || $message === 'This action is unauthorized.') {
                $message = 'Você não tem permissão para isso.';
            }

            return response()->json(['message' => $message], 403);
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            $previous = $e->getPrevious();
            $message = match (true) {
                $previous instanceof ModelNotFoundException => match ($previous->getModel()) {
                    Property::class => 'Imóvel não encontrado.',
                    PropertyImage::class => 'Foto não encontrada.',
                    Lead::class => 'Lead não encontrado.',
                    User::class => 'Perfil não encontrado.',
                    default => 'Não encontrado.',
                },
                $previous === null && $e->getMessage() !== '' && ! str_starts_with($e->getMessage(), 'The route') => $e->getMessage(),
                default => 'Não encontrado.',
            };

            return response()->json(['message' => $message], 404);
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($isApi) {
            return $isApi($request)
                ? response()->json(['message' => 'Muitas tentativas. Espere um minuto e tente de novo.'], 429, $e->getHeaders())
                : null;
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($isApi) {
            return $isApi($request)
                ? response()->json(['message' => 'Método não permitido.'], 405, $e->getHeaders())
                : null;
        });

        $exceptions->render(function (PostTooLargeException $e, Request $request) use ($isApi) {
            return $isApi($request)
                ? response()->json(['message' => 'Os arquivos enviados passam do limite de tamanho.'], 413)
                : null;
        });

        // Erro interno sem stack trace em produção (seção 12)
        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            if (! $isApi($request) || $e instanceof HttpExceptionInterface || config('app.debug')) {
                return null;
            }

            return response()->json(['message' => 'Erro interno. Tente de novo em instantes.'], 500);
        });
    })->create();
