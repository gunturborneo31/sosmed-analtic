<?php

use App\Models\OrganizationalUnit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Singkatan OPD (mis. "diskominfo") — dipakai sebagai bagian depan surel
 * akun operator. Baris yang sudah ada diisi dengan singkatan baku.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizational_units', function (Blueprint $table) {
            $table->string('abbreviation', 40)->nullable()->unique()->after('slug');
        });

        $dipakai = [];

        foreach (DB::table('organizational_units')->get(['id', 'slug', 'type', 'district']) as $unit) {
            $singkatan = OrganizationalUnit::suggestAbbreviation($unit->slug, $unit->type, $unit->district);

            if ($singkatan === null || isset($dipakai[$singkatan])) {
                continue;
            }

            $dipakai[$singkatan] = true;
            DB::table('organizational_units')->where('id', $unit->id)->update(['abbreviation' => $singkatan]);
        }
    }

    public function down(): void
    {
        Schema::table('organizational_units', function (Blueprint $table) {
            $table->dropUnique(['abbreviation']);
            $table->dropColumn('abbreviation');
        });
    }
};
