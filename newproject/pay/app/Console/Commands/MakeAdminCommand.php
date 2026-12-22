<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class MakeAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'pay:make-admin {name} {email}';

    /**
     * The console command description.
     */
    protected $description = 'Crée un utilisateur administrateur pour l\'interface PAY';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $name = (string) $this->argument('name');
        $email = (string) $this->argument('email');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Adresse e-mail invalide.');

            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error("Un administrateur avec l'adresse {$email} existe déjà.");

            return self::FAILURE;
        }

        $password = $this->secret('Mot de passe');
        if (! is_string($password) || strlen($password) < 6) {
            $this->error('Le mot de passe doit contenir au moins 6 caractères.');

            return self::FAILURE;
        }

        $confirmation = $this->secret('Confirmer le mot de passe');
        if ($password !== $confirmation) {
            $this->error('Les mots de passe ne correspondent pas.');

            return self::FAILURE;
        }

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
        ]);

        $this->info("Administrateur {$email} créé avec succès.");

        return self::SUCCESS;
    }
}

