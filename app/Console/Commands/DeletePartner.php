<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Media;
use App\Models\Order;
use App\Models\OrderConsent;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DeletePartner extends Command
{
    protected $signature = 'partners:delete
        {partner_id : ID del partner da eliminare}
        {--dry-run : Mostra solo cosa verrebbe eliminato, senza toccare il DB}
        {--force : Salta la conferma interattiva}';

    protected $description = 'Elimina un partner e tutti i dati collegati (prodotti, utenti, media, consensi). Rifiuta se esistono ordini o fatture.';

    public function handle(): int
    {
        $partnerId = (int) $this->argument('partner_id');
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $partner = Partner::find($partnerId);
        if (! $partner) {
            $this->error("Partner #{$partnerId} non trovato.");

            return self::FAILURE;
        }

        $this->info("Partner: #{$partner->id} — {$partner->partner_name}");

        // Blocker fiscalmente rilevanti: storico ordini e fatture non va mai
        // perso silenziosamente. order_consents ha FK restrict, quindi romperebbe
        // comunque la delete — la includo nel check per un errore chiaro.
        $orders = Order::where('partner_id', $partnerId)->count();
        $invoices = Invoice::where('partner_id', $partnerId)->count();
        $orderConsents = OrderConsent::where('partner_id', $partnerId)->count();

        if ($orders > 0 || $invoices > 0 || $orderConsents > 0) {
            $this->error('Impossibile procedere: il partner ha storico collegato.');
            $this->table(['Entità', 'Conteggio'], [
                ['orders', $orders],
                ['invoices', $invoices],
                ['order_consents', $orderConsents],
            ]);
            $this->comment('Suggerimento: lanciare prima `php artisan orders:purge-partner '.$partnerId.'` o pulire manualmente le fatture.');

            return self::FAILURE;
        }

        $stats = [
            'products' => Product::where('partner_id', $partnerId)->count(),
            'users' => User::where('partner_id', $partnerId)->count(),
            'billing' => DB::table('partner_billings')->where('partner_id', $partnerId)->count(),
            'consents' => DB::table('partner_consents')->where('partner_id', $partnerId)->count(),
            'reports' => DB::table('partner_reports')->where('partner_id', $partnerId)->count(),
            'report_subscriptions' => DB::table('partner_report_subscriptions')->where('partner_id', $partnerId)->count(),
            'reseller_links' => DB::table('product_reseller_partners')->where('partner_id', $partnerId)->count(),
            'customer_consents' => DB::table('customer_consents')->where('partner_id', $partnerId)->count(),
            'media' => Media::where('entity_type', Partner::class)->where('entity_id', $partnerId)->count(),
            'customers_to_unlink' => DB::table('customers')->where('partner_id', $partnerId)->count(),
            'carts_to_unlink' => DB::table('carts')->where('partner_id', $partnerId)->count(),
        ];

        $this->line('Elementi da eliminare / scollegare:');
        $this->table(
            ['Entità', 'Conteggio'],
            collect($stats)->map(fn ($v, $k) => [$k, number_format($v, 0, ',', '.')])->values()->all(),
        );

        if ($dryRun) {
            $this->comment('Dry-run: nessuna modifica al database.');

            return self::SUCCESS;
        }

        if (! $force && ! $this->confirm("Confermi l'eliminazione DEFINITIVA del partner e di tutti i dati elencati?", false)) {
            $this->comment('Operazione annullata.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($partner, $partnerId) {
            // Media: la riga DB scompare col delete esplicito; il file su disco
            // va cancellato a mano (nessun hook model lo fa).
            $mediaRows = Media::where('entity_type', Partner::class)
                ->where('entity_id', $partnerId)
                ->get();
            foreach ($mediaRows as $m) {
                if ($m->file_path) {
                    Storage::disk('public')->delete($m->file_path);
                }
                $m->delete();
            }

            // Products: le FK sui figli (variants, prices, links, faqs, ecc.)
            // sono tutte cascade, basta eliminare i product row.
            Product::where('partner_id', $partnerId)->delete();

            // Users admin/partner collegati: niente FK cascade da partners,
            // vanno eliminati esplicitamente.
            User::where('partner_id', $partnerId)->delete();

            // Il delete del partner fa cascade su billings, consents, reports,
            // subscriptions, reseller_links, customer_consents. Imposta a NULL
            // customers.partner_id e carts.partner_id.
            $partner->delete();
        });

        $this->info("Partner #{$partnerId} eliminato.");

        return self::SUCCESS;
    }
}
