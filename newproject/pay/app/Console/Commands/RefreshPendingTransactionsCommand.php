<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Repositories\FedaPayRepository;
use App\Repositories\MTNMoMoRepository;
use Illuminate\Console\Command;

class RefreshPendingTransactionsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'pay:refresh-pending';

    /**
     * The console command description.
     */
    protected $description = 'Interroge les fournisseurs pour les paiements encore INITIALIZED ou PENDING créés il y a moins de 24 h';

    public function __construct(
        private readonly MTNMoMoRepository $mtnRepository,
        private readonly FedaPayRepository $fedaPayRepository,
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $pending = Transaction::query()
            ->whereIn('type', ['REQUEST PAYMENT FROM USER', 'CREATE PAYMENT URL'])
            ->whereIn('status', ['INITIALIZED', 'PENDING'])
            ->where('created_at', '>=', now()->subHours(24))
            ->whereNotNull('initial_reference')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->unique('initial_reference');

        $count = 0;

        foreach ($pending as $transaction) {
            $reference = $transaction->initial_reference;
            if (! $reference) {
                continue;
            }

            try {
                if ($transaction->service === 'MTN MOMO PAY') {
                    $this->mtnRepository->payment_status_direct($reference, $transaction->origin);
                } elseif ($transaction->service === 'FEDAPAY') {
                    $this->fedaPayRepository->payment_status_direct($reference, $transaction->origin);
                }
                $count++;
            } catch (\Throwable $e) {
                $this->warn("Erreur sur {$reference} : {$e->getMessage()}");
            }
        }

        $this->info("{$count} transaction(s) vérifiée(s).");

        return self::SUCCESS;
    }
}
