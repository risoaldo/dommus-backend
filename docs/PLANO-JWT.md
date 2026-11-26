# Plano: autenticação com JWT

Plano para trocar os tokens do Laravel Sanctum por **JWT de acesso + refresh token**, cobrindo backend, contrato da API, front, testes e deploy.

> **Status: implementado em 17/11/2026**, com as decisões padrão deste plano (HS256, acesso de 15 min, refresh no `localStorage`, `/logout-all` incluído, sem tela de dispositivos). Diferenças em relação ao texto abaixo:
> - **Sem cache da sessão (seção 6):** a checagem da sessão é uma consulta por chave primária. Como o cache em produção é o próprio banco (`CACHE_STORE=database`), o cache não economizaria nada.
> - **Sem migration para apagar `personal_access_tokens` (seção 9):** como o backend ainda não foi para produção (seção 14), a migration que criava a tabela foi removida, em vez de criar outra para apagá-la.
> - **Os botões "Sair" do painel e do admin no front** só apagavam o `localStorage`; agora chamam `authApi.logout()`, para a sessão ser encerrada no servidor.

- **Data:** 17/11/2026
- **Base:** `DOMMUS-BACKEND.md` (seção 3), código atual do backend e `dommus-frontend/src/services/api.ts`.
- **Muda o contrato da seção 3 da especificação.** Depois de aprovado, a seção 3 do `DOMMUS-BACKEND.md` precisa ser atualizada (ver a seção 12 deste plano).

---

## Sumário
1. [Objetivo e decisões](#1-objetivo-e-decisões)
2. [Como vai funcionar](#2-como-vai-funcionar)
3. [O token de acesso (JWT)](#3-o-token-de-acesso-jwt)
4. [Refresh token e sessões](#4-refresh-token-e-sessões)
5. [Endpoints](#5-endpoints)
6. [Validação do token em cada requisição](#6-validação-do-token-em-cada-requisição)
7. [Chaves e configuração](#7-chaves-e-configuração)
8. [Segurança](#8-segurança)
9. [Mudanças no backend, arquivo por arquivo](#9-mudanças-no-backend-arquivo-por-arquivo)
10. [Mudanças no front](#10-mudanças-no-front)
11. [Testes](#11-testes)
12. [Documentação](#12-documentação)
13. [Ordem de implementação](#13-ordem-de-implementação)
14. [Deploy e migração](#14-deploy-e-migração)
15. [Decisões em aberto](#15-decisões-em-aberto)

---

## 1. Objetivo e decisões

### O que muda
| Hoje (Sanctum) | Com JWT |
|---|---|
| Token opaco `1\|abc...`, conferido no banco a cada requisição | JWT assinado, curto (15 min), conferido pela assinatura |
| Validade de 30 dias desde o último uso | Acesso de 15 min + **refresh token** de 30 dias, renovado a cada uso |
| Logout apaga o token | Logout revoga a **sessão**: o JWT para de valer na hora e o refresh também |
| Front não renova nada; em `401` vai para o login | Front tenta `POST /refresh` uma vez antes de mandar para o login |

### O que não muda
- Cabeçalho `Authorization: Bearer <token>` e o campo `token` na resposta do login e do cadastro.
- Senha errada é `422`; `401` só para token ausente, inválido, expirado ou revogado em rota que exige login.
- Em rota pública, token inválido ou expirado = visitante anônimo, nunca `401`.
- `is_admin` continua calculado a partir de `staff_members`, no `User` da resposta.
- Mensagens em português e formato de erro da seção 2 da especificação.

### Decisões tomadas neste plano (podem ser revistas na seção 15)
| Assunto | Decisão | Por quê |
|---|---|---|
| Biblioteca | `firebase/php-jwt` + guard próprio do Laravel | Pequena, mantida, sem acoplamento; os pacotes "jwt-auth" para Laravel costumam demorar a suportar versões novas do framework |
| Algoritmo | **HS256** com segredo de 256 bits | Só o próprio backend valida o token. Se outro serviço precisar validar, trocar para RS256/EdDSA com chave pública (ver 7.3) |
| Revogação | Cada JWT carrega o id da **sessão** (`sid`); o guard confere se a sessão está ativa (1 consulta por chave primária) | Logout precisa cortar o acesso na hora (seção 3.7 da especificação). Uma lista de bloqueio por `jti` daria o mesmo custo com mais complexidade |
| Validade do acesso | 15 minutos | Curto o bastante para limitar o estrago de um token vazado |
| Validade do refresh | 30 dias desde o último uso, com **rotação** a cada uso | Mantém a regra atual dos 30 dias de inatividade |
| Onde o front guarda | `localStorage` (como hoje) | O front e a API estão em origens diferentes e a especificação proíbe cookies/credenciais. Risco de XSS discutido em 8.3 |

---

## 2. Como vai funcionar

```
Front                                   Backend                                Banco
  │ POST /login {email, password}         │                                      │
  │ ────────────────────────────────────▶ │ cria auth_sessions (refresh hash) ──▶ │
  │ ◀──────────────────────────────────── │ devolve JWT (15 min) + refresh (30 d) │
  │                                       │                                      │
  │ GET /my-properties  Bearer <JWT>      │ assinatura + exp + sessão ativa? ──▶ │
  │ ◀──────────────────────────────────── │ 200                                  │
  │                                       │                                      │
  │ (15 min depois) GET /my-leads         │ JWT expirado → 401                   │
  │ POST /refresh {refresh_token}         │ confere hash, gira o refresh ──────▶ │
  │ ◀──────────────────────────────────── │ novo JWT + novo refresh              │
  │ repete GET /my-leads                  │ 200                                  │
  │                                       │                                      │
  │ POST /logout  Bearer <JWT>            │ revoked_at = agora ─────────────────▶ │
  │                                       │ JWT e refresh desta sessão morrem    │
```

---

## 3. O token de acesso (JWT)

### 3.1 Cabeçalho
```json
{ "alg": "HS256", "typ": "JWT", "kid": "2026-11" }
```
`kid` identifica a chave usada, para permitir troca de chave sem derrubar todo mundo (7.2).

### 3.2 Claims
| Claim | Exemplo | Regra |
|---|---|---|
| `iss` | `https://api.itsrisoaldo.com.br` | `APP_URL`; conferido na validação |
| `aud` | `dommus-web` | conferido na validação |
| `sub` | `"9"` | id do usuário, **como string** (padrão do JWT) |
| `sid` | `"01JD3K..."` | id da sessão em `auth_sessions` (ULID) |
| `jti` | `"01JD3M..."` | id único do token (ULID), para log e auditoria |
| `iat` | `1763380800` | emitido em |
| `nbf` | `1763380800` | não vale antes de |
| `exp` | `1763381700` | `iat` + 15 min |

**Fora do token:** e-mail, nome, telefone, `is_admin`, `account_type`. O JWT é só codificado em base64, não criptografado: qualquer um que o tenha consegue ler o conteúdo. Além disso, permissões no token ficariam velhas até expirar (um admin desligado continuaria admin por até 15 min). O usuário e o papel são lidos do banco a cada requisição, como hoje.

### 3.3 Tamanho
Cerca de 300 bytes. Cabe em qualquer cabeçalho.

---

## 4. Refresh token e sessões

### 4.1 Nova tabela `auth_sessions`
Substitui `personal_access_tokens`.

| Coluna | Tipo | Regras |
|---|---|---|
| `id` | char(26) PK | ULID; é o `sid` do JWT |
| `user_id` | FK `users`, cascade on delete | |
| `refresh_token_hash` | char(64), único | SHA-256 do refresh token atual. **Nunca o token puro** |
| `previous_refresh_token_hash` | char(64), nullable, índice | hash do refresh anterior, para detectar reuso (4.4) |
| `name` | string(100), nullable | ex: `web` |
| `user_agent` | string(255), nullable | para uma futura tela "dispositivos conectados" |
| `ip_hash` | char(64), nullable | `sha256(ip + APP_KEY)`; sem IP puro (mesma regra das visitas) |
| `last_used_at` | timestamp | atualizado a cada refresh |
| `expires_at` | timestamp | `last_used_at` + 30 dias |
| `revoked_at` | timestamp, nullable | preenchido no logout, na troca de senha ou ao detectar reuso |
| `revoked_reason` | string(30), nullable | `logout`, `logout_all`, `reuse_detected`, `password_reset`, `admin` |
| `created_at`, `updated_at` | timestamp | |

Índices: `user_id`, `expires_at`, único em `refresh_token_hash`.

### 4.2 Refresh token
- **Opaco**, não é JWT: 64 caracteres aleatórios de `random_bytes(48)` em base64url, com prefixo para facilitar a identificação em logs vazados: `drt_<aleatório>`.
- Só o hash SHA-256 vai para o banco.
- Vale por **30 dias desde o último uso**. Cada `POST /refresh` estende o prazo.

### 4.3 Rotação
A cada `POST /refresh`:
1. Acha a sessão pelo hash do refresh enviado.
2. Confere: não revogada, `expires_at` no futuro, usuário existe.
3. Gera um refresh novo. O hash atual vai para `previous_refresh_token_hash`, e o novo vai para `refresh_token_hash`.
4. Atualiza `last_used_at` e `expires_at`.
5. Devolve um JWT novo (mesmo `sid`) e o refresh novo.

Tudo dentro de uma transação com `lockForUpdate` na sessão, para dois refresh simultâneos não gerarem duas cadeias.

### 4.4 Detecção de reuso
Se chegar um refresh que bate com `previous_refresh_token_hash` (já foi trocado), alguém está usando um token roubado ou antigo. A sessão inteira é revogada (`reuse_detected`) e a resposta é `401`.

**Tolerância de corrida:** abas diferentes do navegador podem chamar `/refresh` quase juntas. Se o refresh anterior for reapresentado em até **10 segundos** depois da rotação, devolver os mesmos tokens novos em vez de revogar. Para isso, guardar por 10 s em cache (`refresh:grace:<hash anterior>`) a resposta já emitida.

### 4.5 Limpeza
Tarefa diária: apagar sessões com `expires_at` vencido há mais de 7 dias ou revogadas há mais de 7 dias. Substitui a tarefa `prune-inactive-tokens` de `routes/console.php`.

---

## 5. Endpoints

### 5.1 `POST /register` e `POST /login`
Mesmo corpo de hoje. Resposta (`201` no cadastro, `200` no login):
```json
{
  "user": { "...": "User completo, com is_admin" },
  "token": "eyJhbGciOiJIUzI1NiIs...",
  "token_type": "Bearer",
  "expires_in": 900,
  "refresh_token": "drt_q3Vf...",
  "refresh_expires_in": 2592000
}
```
- `token` mantém o nome atual: o front continua lendo `response.token` sem mudança.
- `expires_in` e `refresh_expires_in` em segundos.
- Login com senha errada: continua `422` "E-mail ou senha incorretos.". Limite: 5/min por e-mail+IP.

### 5.2 `POST /refresh` (novo, público)
Corpo: `{ "refresh_token": "drt_..." }`. **Não** exige o JWT (ele pode já estar expirado).

| Situação | Resposta |
|---|---|
| Válido | `200` com o mesmo formato do login (`user`, `token`, `refresh_token`...) |
| Ausente ou mal formado | `422` "Sessão inválida. Entre de novo." |
| Desconhecido, expirado ou revogado | `401` "Sua sessão expirou. Entre de novo." |
| Reuso detectado (4.4) | `401` com a mesma mensagem; a sessão é revogada |

Limite: 30/min por IP. O `user` vem junto para o front atualizar o `dommus_user` (por exemplo, `is_admin` que mudou).

### 5.3 `POST /logout`
Exige JWT válido. Revoga a sessão do `sid` do token (`revoked_reason = logout`): o JWT atual e o refresh dela param de valer na hora. `200` `{ "message": "Sessão encerrada." }`.

O front pode mandar também `{ "refresh_token": "..." }`. Se o JWT já tiver expirado, o logout revoga pela sessão do refresh, para o front não precisar renovar só para sair.

### 5.4 `POST /logout-all` (novo, opcional)
Revoga todas as sessões do usuário (`logout_all`). `200` `{ "message": "Todas as sessões foram encerradas." }`. Útil para "sair de todos os dispositivos" e no futuro reset de senha (seção 3.8 da especificação, que passa a revogar todas as sessões).

### 5.5 Demais rotas
Sem mudança de caminho ou corpo. Só trocam o middleware `auth:sanctum` por `auth:jwt`.

### 5.6 Cabeçalho em `401`
Toda resposta `401` de rota logada leva também:
```
WWW-Authenticate: Bearer error="invalid_token"
```
Com `error_description="expired"` quando o motivo for só expiração. O front não precisa ler o cabeçalho (ele tenta o refresh em qualquer `401`), mas ajuda a depurar.

---

## 6. Validação do token em cada requisição

Guard próprio `jwt`, registrado com `Auth::extend('jwt', ...)` e configurado em `config/auth.php`:
```php
'guards' => [
    'jwt' => ['driver' => 'jwt', 'provider' => 'users'],
],
```

Ordem das checagens (para no primeiro erro, e qualquer erro = sem usuário):
1. Cabeçalho `Authorization: Bearer <jwt>` presente.
2. `kid` conhecido (7.2) e `alg` exatamente `HS256`. **Nunca** aceitar `alg` vindo do token (proteção contra `alg: none` e troca de algoritmo).
3. Assinatura válida.
4. `exp`, `nbf` e `iat` com tolerância de 30 s de relógio.
5. `iss` e `aud` iguais aos configurados.
6. Sessão `sid` existe, `revoked_at` nulo, `expires_at` no futuro, e `user_id` igual ao `sub`.
7. Usuário `sub` existe.

**Rota logada** (`auth:jwt`): sem usuário → `AuthenticationException` → `401` "Sua sessão expirou. Entre de novo." (já tratado em `bootstrap/app.php`).

**Rota pública** (token opcional): `auth('jwt')->user()` devolve `null` em qualquer falha. Mantém a regra da seção 3.5 da especificação. Hoje isso é feito em `PropertyController::optionalUser()`.

**Custo:** a checagem 6 é uma consulta por chave primária. Para não pesar, guardar em cache por 60 s o resultado "sessão ativa" (`jwt:session:<sid>`), e o logout apaga essa chave. Assim a revogação continua imediata.

---

## 7. Chaves e configuração

### 7.1 Variáveis de ambiente
```dotenv
JWT_SECRET=          # base64 de 32 bytes aleatórios; gerar com php artisan jwt:secret
JWT_KEY_ID=2026-11   # kid da chave atual
JWT_PREVIOUS_SECRET= # chave anterior, aceita só para validar durante a troca (7.2)
JWT_PREVIOUS_KEY_ID=
JWT_ISSUER="${APP_URL}"
JWT_AUDIENCE=dommus-web
JWT_ACCESS_TTL=15        # minutos
JWT_REFRESH_TTL_DAYS=30  # substitui TOKEN_TTL_DAYS
JWT_LEEWAY=30            # segundos de tolerância de relógio
```
- Novo arquivo `config/jwt.php` lendo essas variáveis. O código nunca chama `env()` fora de `config/`.
- O segredo **não** é o `APP_KEY`: trocar um não pode derrubar o outro.
- Comando `php artisan jwt:secret` gera o segredo e grava no `.env` (como o `key:generate`).

### 7.2 Troca de chave sem derrubar ninguém
1. Copiar a chave atual para `JWT_PREVIOUS_*` e gerar uma nova em `JWT_SECRET`/`JWT_KEY_ID`.
2. Tokens novos saem com o `kid` novo; os antigos ainda validam pela chave anterior.
3. Depois de 15 min (a validade do acesso), apagar `JWT_PREVIOUS_*`.

Os refresh tokens não dependem da chave, então ninguém precisa entrar de novo.

### 7.3 Se um dia outro serviço precisar validar o token
Trocar para **RS256** (ou EdDSA): o backend assina com a chave privada e publica a chave pública em `GET /.well-known/jwks.json`. A estrutura do plano não muda; só a assinatura e a configuração das chaves.

---

## 8. Segurança

### 8.1 Checklist
- [ ] `alg` fixo no servidor; rejeitar `none` e qualquer outro.
- [ ] Segredo com 256 bits ou mais, fora do repositório, diferente em cada ambiente.
- [ ] Só hashes de refresh token no banco.
- [ ] Rotação de refresh com detecção de reuso (4.3, 4.4).
- [ ] Logout, troca de senha e desligamento da equipe revogam sessões na hora.
- [ ] Nada pessoal nas claims (3.2).
- [ ] Token e refresh nunca em URL, em log ou em mensagem de erro.
- [ ] Limites: `/login` 5/min, `/register` 3/min, `/refresh` 30/min.
- [ ] HTTPS obrigatório em produção (já previsto na seção 12 da especificação).

### 8.2 Equipe desligada
Quando `staff_members.is_active` vira `false`, o `is_admin` já some na próxima requisição, porque é lido do banco. Revogar as sessões não é necessário, mas é recomendável. Fazer isso num evento do model `StaffMember`.

### 8.3 Tokens no `localStorage`
Continua o risco já descrito na seção 12 da especificação: um XSS consegue ler o token. Com JWT de 15 min o JWT vazado vale pouco tempo, mas o refresh vazado vale até 30 dias (ou até o dono usar o dele, quando o reuso é detectado e a sessão cai).

Mitigações: Content-Security-Policy no site do front, nunca renderizar HTML vindo de usuário, e a detecção de reuso.

A alternativa mais segura seria o refresh em **cookie `HttpOnly`, `Secure`, `SameSite=Strict`** num endpoint só para isso. Isso exige o front e a API no mesmo domínio raiz e liberar credenciais no CORS, o que contraria a seção 2 da especificação hoje. Fica como decisão em aberto (15.3).

---

## 9. Mudanças no backend, arquivo por arquivo

### Dependências
| Ação | Pacote |
|---|---|
| adicionar | `firebase/php-jwt` (confirmar a versão estável atual no momento da instalação) |
| remover | `laravel/sanctum` |

### Novos arquivos
| Arquivo | Conteúdo |
|---|---|
| `config/jwt.php` | configuração da seção 7.1 |
| `database/migrations/xxxx_create_auth_sessions_table.php` | tabela da seção 4.1 |
| `database/migrations/xxxx_drop_personal_access_tokens_table.php` | remove a tabela do Sanctum |
| `app/Models/AuthSession.php` | model com `HasUlids`, casts de datas, `scopeActive()`, `revoke(string $reason)` |
| `app/Services/Jwt/JwtIssuer.php` | gera o JWT a partir de usuário + sessão |
| `app/Services/Jwt/JwtDecoder.php` | valida assinatura, `kid`, claims e tolerância; devolve as claims ou lança exceção |
| `app/Services/Jwt/AuthSessionService.php` | `start()`, `refresh()` (rotação e reuso), `revoke()`, `revokeAll()` |
| `app/Auth/JwtGuard.php` | guard da seção 6 (implementa `Illuminate\Contracts\Auth\Guard`) |
| `app/Http/Requests/RefreshTokenRequest.php` | valida `refresh_token` |
| `app/Http/Resources/AuthTokenResource.php` | resposta da seção 5.1 |
| `app/Console/Commands/GenerateJwtSecret.php` | `php artisan jwt:secret` |
| `tests/Feature/JwtAuthTest.php`, `tests/Feature/RefreshTokenTest.php`, `tests/Unit/JwtDecoderTest.php` | seção 11 |

### Arquivos alterados
| Arquivo | Mudança |
|---|---|
| `config/auth.php` | guard `jwt` |
| `app/Providers/AppServiceProvider.php` | registrar o guard com `Auth::extend('jwt', ...)`; remover `Sanctum::authenticateAccessTokensUsing`; limiter `refresh` |
| `app/Models/User.php` | trocar `HasApiTokens` pela relação `authSessions()` |
| `app/Http/Controllers/AuthController.php` | `tokenResponse()` com o novo formato; `refresh()`; `logout()` pela sessão; `logoutAll()` |
| `app/Http/Controllers/PropertyController.php` | `optionalUser()` usa `auth('jwt')` |
| `routes/api.php` | `auth:sanctum` → `auth:jwt`; rotas `/refresh` e `/logout-all` |
| `bootstrap/app.php` | cabeçalho `WWW-Authenticate` no `401` (5.6) |
| `routes/console.php` | limpeza de `auth_sessions` no lugar da de tokens |
| `config/dommus.php` | remover `token_ttl_days` (vai para `config/jwt.php`) |
| `config/scramble.php` | o esquema de segurança passa a ser detectado por `auth:jwt` (ajustar o padrão de middleware se preciso) e o Swagger mostra `bearerFormat: JWT` |
| `.env.example` | variáveis da seção 7.1; remover `TOKEN_TTL_DAYS` |
| `tests/Feature/*.php` | trocar `actingAs($user, 'sanctum')` e `Sanctum::actingAs()` por um helper `actingAsJwt()` no `TestCase` |
| `config/sanctum.php` | apagar |

---

## 10. Mudanças no front

Arquivo principal: `dommus-frontend/src/services/api.ts`.

1. **Guardar o refresh:** nova chave `localStorage.dommus_refresh_token`, gravada no login, no cadastro e em cada refresh. Apagada junto com `dommus_token` e `dommus_user`, inclusive em `DashboardHeader.tsx` e `AdminLayout.tsx`, que hoje removem as chaves por conta própria.
2. **Renovar em `401`:** no `request()`, ao receber `401` numa rota que não seja `/login`, `/register` ou `/refresh`:
   - chamar `POST /refresh` **uma vez**, compartilhando a mesma promessa entre requisições simultâneas (senão cinco chamadas em paralelo geram cinco refresh e o reuso derruba a sessão);
   - deu certo: salvar o token, o refresh e o `user` novos e repetir a requisição original;
   - falhou: fazer o que faz hoje (limpar o `localStorage` e mandar para `/login`).
3. **Uploads** (`uploadAvatar` e `propertyImageApi.upload`): hoje usam `fetch` direto e não tratam `401` (pendência 17.8 da especificação). Passar a usar a mesma lógica de renovação, senão um upload depois de 15 min de formulário aberto falha.
4. **Logout:** mandar também o `refresh_token` no corpo (5.3).
5. **Tipo `AuthResponse`:** adicionar `expires_in`, `refresh_token` e `refresh_expires_in`.
6. **Mock (`mockApi.ts`):** devolver os campos novos e aceitar `/refresh`, para o modo `VITE_USE_MOCK=true` continuar funcionando.
7. **Opcional:** renovar antes de expirar (por exemplo, aos 13 min, usando o `expires_in`), para evitar o `401` na maioria dos casos.

---

## 11. Testes

### 11.1 Os testes atuais
Os 71 testes continuam valendo. Só muda o jeito de autenticar: um helper `actingAsJwt(User $user)` no `TestCase`, que cria a sessão e manda o cabeçalho com um JWT real (sem atalhos de "fingir login"), para o guard ser testado de verdade em todas as rotas.

### 11.2 Novos testes
**Login e emissão**
- Login e cadastro devolvem `token` (JWT com 3 partes), `expires_in = 900`, `refresh_token` com prefixo `drt_` e `refresh_expires_in`.
- O JWT tem `sub`, `sid`, `iss`, `aud`, `exp` corretos e não tem e-mail nem `is_admin`.
- O banco guarda só o hash do refresh.

**Validação**
- Token expirado (viajar 16 min no tempo) → `401` em rota logada, visitante em rota pública.
- Assinatura errada, `alg: none`, `alg` trocado, `kid` desconhecido, `iss` ou `aud` errados → `401`.
- Token assinado com a chave anterior ainda vale durante a troca (7.2) e deixa de valer depois.
- Tolerância de 30 s de relógio em `nbf` e `exp`.
- Usuário apagado → `401`.

**Refresh**
- Refresh válido devolve tokens novos, e o refresh antigo deixa de funcionar.
- Refresh com 31 dias sem uso → `401`.
- Usar o refresh a cada 20 dias mantém a sessão viva por mais de 30 dias.
- Reuso do refresh anterior depois de 10 s → `401` e a sessão inteira revogada (o JWT dela também para de valer).
- Reuso dentro de 10 s → recebe os mesmos tokens novos, sessão continua.
- Dois refresh simultâneos não criam duas cadeias.
- `/refresh` limitado a 30/min.

**Logout**
- Logout revoga na hora: o mesmo JWT recebe `401` na requisição seguinte, mesmo antes de expirar.
- Logout com JWT expirado e `refresh_token` no corpo revoga a sessão.
- `logout-all` derruba todas as sessões do usuário e não mexe nas de outros.
- Sessões de outros dispositivos continuam valendo depois de um logout simples.

**Equipe**
- Membro da equipe desligado perde o `/admin` na próxima requisição.

**Manutenção**
- A tarefa diária apaga sessões vencidas e revogadas antigas.
- `jwt:secret` gera um segredo de 32 bytes.

---

## 12. Documentação

- **`DOMMUS-BACKEND.md`:** reescrever a seção 3 (modelo, emissão, refresh, logout, 401), a 5.8 (`personal_access_tokens` → `auth_sessions`), a 5.9 (limpeza), a 8.1 e a 8.2 (endpoints `/refresh` e `/logout-all`, resposta do login), a 12 (limite do `/refresh`), a 14 (variáveis `JWT_*` e o `jwt:secret` no passo a passo do deploy) e a 21.5 (sai o Sanctum). Registrar a mudança na seção 22.
- **Swagger (`/docs/api`):** os títulos e descrições das rotas de autenticação explicam o refresh; o esquema de segurança passa a dizer `JWT`.
- **`CHANGELOG.md` do front:** registrar a mudança de contrato.

---

## 13. Ordem de implementação

| # | Etapa | Entrega | Estimativa |
|---|---|---|---|
| 1 | Configuração e chaves | `config/jwt.php`, `jwt:secret`, `.env.example` | 0,5 dia |
| 2 | Emissão e validação do JWT | `JwtIssuer`, `JwtDecoder` com testes unitários | 1 dia |
| 3 | Sessões | migration `auth_sessions`, `AuthSession`, `AuthSessionService` (rotação e reuso) | 1 dia |
| 4 | Guard | `JwtGuard`, `config/auth.php`, rotas com `auth:jwt`, rota pública com token opcional | 0,5 dia |
| 5 | Endpoints | login, cadastro, `/refresh`, `/logout`, `/logout-all` | 0,5 dia |
| 6 | Migrar os testes | helper `actingAsJwt()`, todos os 71 passando | 0,5 dia |
| 7 | Testes novos | seção 11.2 | 1 dia |
| 8 | Remover o Sanctum | pacote, config, tabela, `HasApiTokens` | 0,5 dia |
| 9 | Front | seção 10, incluindo uploads e mock | 1 a 1,5 dia |
| 10 | Documentação | seção 12 | 0,5 dia |
| | **Total** | | **cerca de 7 dias** |

As etapas 1 a 8 podem ir num único PR do backend. O front (etapa 9) precisa entrar **junto** com o deploy do backend, porque o `request()` atual não sabe renovar e mandaria o usuário para o login a cada 15 min.

---

## 14. Deploy e migração

- **Sem usuários reais ainda:** o backend não está em produção (o front roda com o mock). Não é preciso conviver com os dois tipos de token: a troca pode ser direta.
- **Se o deploy acontecer antes do JWT** e já houver contas usando Sanctum: aceitar os dois guards por um período (`auth:jwt,sanctum`) e, no primeiro uso de um token Sanctum, trocá-lo por uma sessão JWT. Só remover o Sanctum (etapa 8) depois de 30 dias, quando todos os tokens antigos já tiverem expirado.
- **Na Hostinger:** gerar o `JWT_SECRET` no servidor (`php artisan jwt:secret`) e nunca copiar o de desenvolvimento. Rodar `php artisan migrate --force` e `php artisan config:cache`.
- **Relógio do servidor:** conferir se está sincronizado (NTP). A tolerância de 30 s cobre pequenas diferenças.

---

## 15. Decisões em aberto

1. **Motivo do JWT:** se for para outro serviço (app, parceiro, outro backend) validar o token sozinho, usar **RS256 com JWKS** desde o começo (7.3) e a checagem de sessão (6, passo 6) passa a valer só dentro desta API. Se for só para esta API e o front, o plano fica como está.
2. **Validade do acesso:** 15 min está bom? Mais curto aumenta a segurança e o número de refresh.
3. **Onde guardar o refresh no front:** `localStorage` (plano atual, simples) ou cookie `HttpOnly` (mais seguro, exige mudar o CORS e o domínio, 8.3).
4. **`/logout-all` agora ou depois?** Barato de fazer junto; a tela "sair de todos os dispositivos" pode vir depois.
5. **Tela "dispositivos conectados":** os dados já ficam em `auth_sessions` (`user_agent`, `last_used_at`). Fazer agora ou deixar para depois?
