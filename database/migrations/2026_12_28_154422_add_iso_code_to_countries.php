<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('countries', function (Blueprint $table) {
            $table->char('iso_code', 2)->nullable()->after('name');
        });

        // Backfill: nomi italiani comuni → ISO 3166-1 alpha-2.
        $map = [
            'Italia' => 'it', 'Francia' => 'fr', 'Germania' => 'de', 'Spagna' => 'es',
            'Regno Unito' => 'gb', 'Stati Uniti' => 'us', 'Svizzera' => 'ch', 'Austria' => 'at',
            'Belgio' => 'be', 'Paesi Bassi' => 'nl', 'Olanda' => 'nl', 'Portogallo' => 'pt',
            'Grecia' => 'gr', 'Polonia' => 'pl', 'Repubblica Ceca' => 'cz', 'Ungheria' => 'hu',
            'Svezia' => 'se', 'Norvegia' => 'no', 'Danimarca' => 'dk', 'Finlandia' => 'fi',
            'Irlanda' => 'ie', 'Romania' => 'ro', 'Bulgaria' => 'bg', 'Croazia' => 'hr',
            'Slovenia' => 'si', 'Slovacchia' => 'sk', 'Lussemburgo' => 'lu', 'Malta' => 'mt',
            'Cipro' => 'cy', 'Estonia' => 'ee', 'Lettonia' => 'lv', 'Lituania' => 'lt',
            'San Marino' => 'sm', 'Città del Vaticano' => 'va', 'Monaco' => 'mc', 'Albania' => 'al',
            'Serbia' => 'rs', 'Canada' => 'ca', 'Australia' => 'au', 'Giappone' => 'jp',
            'Cina' => 'cn', 'Brasile' => 'br', 'Argentina' => 'ar', 'Messico' => 'mx',
            'Russia' => 'ru', 'Ucraina' => 'ua', 'Turchia' => 'tr', 'Marocco' => 'ma',
            'Tunisia' => 'tn', 'Egitto' => 'eg', 'Sudafrica' => 'za', 'India' => 'in',
            'Corea del Sud' => 'kr', 'Thailandia' => 'th', 'Vietnam' => 'vn', 'Indonesia' => 'id',
            'Nuova Zelanda' => 'nz', 'Islanda' => 'is', 'Bosnia ed Erzegovina' => 'ba',
            'Macedonia del Nord' => 'mk', 'Montenegro' => 'me', 'Moldavia' => 'md',
            'Bielorussia' => 'by', 'Andorra' => 'ad', 'Liechtenstein' => 'li',
        ];

        foreach ($map as $name => $iso) {
            DB::table('countries')->where('name', $name)->update(['iso_code' => $iso]);
        }
    }

    public function down(): void
    {
        Schema::table('countries', function (Blueprint $table) {
            $table->dropColumn('iso_code');
        });
    }
};
