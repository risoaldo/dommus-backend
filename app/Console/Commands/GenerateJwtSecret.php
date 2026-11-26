<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

/**
 * Gera o JWT_SECRET (docs/PLANO-JWT.md, seção 7.1), como o key:generate faz com o APP_KEY.
 */
#[Signature('jwt:secret {--show : Só mostra o segredo, sem gravar} {--force : Grava mesmo em produção ou se já existir}')]
#[Description('Gera o segredo de assinatura dos tokens JWT')]
class GenerateJwtSecret extends Command
{
    use ConfirmableTrait;

    public function handle(): int
    {
        $secret = 'base64:'.base64_encode(random_bytes(32));

        if ($this->option('show')) {
            $this->line($secret);

            return self::SUCCESS;
        }

        $path = $this->laravel->environmentFilePath();

        if (! is_file($path)) {
            $this->components->error('Arquivo .env não encontrado.');

            return self::FAILURE;
        }

        $contents = file_get_contents($path);
        $hasSecret = preg_match('/^JWT_SECRET=.+$/m', $contents) === 1;

        if ($hasSecret && ! $this->option('force') && ! $this->confirm('JWT_SECRET já existe. Trocar derruba todos os tokens de acesso em uso. Continuar?')) {
            return self::FAILURE;
        }

        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        $line = "JWT_SECRET={$secret}";
        $contents = preg_match('/^JWT_SECRET=.*$/m', $contents) === 1
            ? preg_replace('/^JWT_SECRET=.*$/m', $line, $contents)
            : rtrim($contents, "\n")."\n{$line}\n";

        file_put_contents($path, $contents);
        $this->laravel['config']['jwt.secret'] = $secret;

        $this->components->info('JWT_SECRET gerado.');

        return self::SUCCESS;
    }
}
