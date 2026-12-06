<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('portofolio') || ! Schema::hasColumn('portofolio', 'foto')) {
            return;
        }

        $demoRows = DB::table('portofolio')
            ->where('foto', 'portofolio/sample-portofolio.png')
            ->orderBy('id_portofolio')
            ->get(['id_portofolio', 'narasi']);

        foreach ($demoRows as $row) {
            $text = mb_strtolower((string) ($row->narasi ?? ''));
            if (str_contains($text, 'sains') || str_contains($text, 'eksperimen') || str_contains($text, 'air')) {
                $target = 'portofolio/portfolio-demo-2.jpg';
            } elseif (str_contains($text, 'merapikan') || str_contains($text, 'kemandirian') || str_contains($text, 'bercerita') || str_contains($text, 'doa')) {
                $target = 'portofolio/portfolio-demo-3.jpg';
            } elseif (str_contains($text, 'mewarnai') || str_contains($text, 'pohon') || str_contains($text, 'geometri') || str_contains($text, 'menggambar')) {
                $target = 'portofolio/portfolio-demo-1.jpg';
            } else {
                $target = 'portofolio/portfolio-demo-'.(((int) $row->id_portofolio % 3) + 1).'.jpg';
            }

            DB::table('portofolio')
                ->where('id_portofolio', $row->id_portofolio)
                ->update(['foto' => $target]);
        }
    }

    public function down(): void
    {
        // Non-destructive demo photo path update
    }
};
