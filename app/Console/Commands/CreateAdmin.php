<?php

namespace App\Console\Commands;

use App\Models\StaffMember;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Cria (ou reativa) um admin da equipe Dommus (seção 5.2).
 */
#[Signature('dommus:create-admin {--email= : E-mail de login} {--name=Equipe Dommus : Nome exibido} {--username=equipe-dommus : Username fixo} {--full-name= : Nome completo do membro da equipe} {--password= : Senha (pergunta se não vier)}')]
#[Description('Cria o usuário admin da equipe Dommus')]
class CreateAdmin extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower($this->option('email') ?: text('E-mail do admin', required: true));
        $password = $this->option('password') ?: password('Senha (mínimo 6 caracteres)', required: true);
        $name = $this->option('name');
        $fullName = $this->option('full-name') ?: $name;

        $validator = Validator::make(compact('email', 'password'), [
            'email' => ['required', 'email'],
            'password' => ['required', 'min:6'],
        ]);

        if ($validator->fails()) {
            $this->components->error($validator->errors()->first());

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($email, $password, $name, $fullName) {
            $user = User::firstWhere('email', $email);

            if ($user === null) {
                $username = $this->option('username');

                if (User::where('username', $username)->exists()) {
                    $username .= '-'.substr(bin2hex(random_bytes(3)), 0, 6);
                }

                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                    'username' => $username,
                ]);
            } else {
                $user->update(['password' => $password]);
            }

            // A conta da equipe é só admin: sem tipo e sem CRECI (seção 4.2)
            $user->forceFill(['account_type' => null, 'creci' => null])->save();

            StaffMember::updateOrCreate(['user_id' => $user->id], [
                'full_name' => $fullName,
                'role' => 'admin',
                'is_active' => true,
                'started_at' => now()->toDateString(),
                'ended_at' => null,
            ]);

            return $user;
        });

        $this->components->info("Admin pronto: {$user->email} (id {$user->id}).");

        return self::SUCCESS;
    }
}
