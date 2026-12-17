<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ForcePasswordReset extends Command
{
    protected $signature = 'security:force-password-reset
        {--all : Marca tutti gli utenti}
        {--role= : Marca solo gli utenti con questo ruolo Spatie (es. partner-admin)}
        {--email= : Marca solo l\'utente con questa email}
        {--dry-run : Mostra chi verrebbe marcato senza scrivere}
        {--invalidate-sessions : Invalida anche le sessioni attive (richiede session driver=database)}';

    protected $description = 'Imposta must_change_password=true per forzare il cambio al prossimo login';

    public function handle(): int
    {
        $query = User::query();

        if ($email = $this->option('email')) {
            $query->where('email', $email);
        } elseif ($role = $this->option('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $role));
        } elseif (! $this->option('all')) {
            $this->error('Specifica --all, --role=X o --email=X per selezionare gli utenti.');

            return self::FAILURE;
        }

        $count = $query->count();
        if ($count === 0) {
            $this->warn('Nessun utente corrisponde ai criteri.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info("Verrebbero marcati {$count} utenti. Nessuna modifica effettuata.");
            $query->get(['id', 'email'])->each(fn ($u) => $this->line("  - #{$u->id} {$u->email}"));

            return self::SUCCESS;
        }

        if (! $this->confirm("Marcare {$count} utenti con must_change_password=true?", false)) {
            $this->warn('Annullato.');

            return self::SUCCESS;
        }

        $affected = $query->update(['must_change_password' => true]);
        $this->info("Marcati {$affected} utenti. Al prossimo login dovranno cambiare la password.");

        if ($this->option('invalidate-sessions')) {
            if (config('session.driver') !== 'database') {
                $this->warn('--invalidate-sessions saltato: session driver non è database.');
            } else {
                $deleted = DB::table(config('session.table', 'sessions'))->delete();
                $this->info("Invalidate {$deleted} sessioni attive.");
            }
        }

        return self::SUCCESS;
    }
}
