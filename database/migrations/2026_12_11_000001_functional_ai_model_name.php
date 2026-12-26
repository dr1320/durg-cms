<?php
// DURG-CMS 3.2.0-rc9: units up to DURG-FW 4.0.40 reported the third-party name of their language model; the interface
// shows a functional name only ("DURG AI language model"). Stored unit summaries are rewritten once.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('firewall_summaries')->select('id', 'data')->get() as $row) {
            $d = json_decode((string) $row->data, true);
            if (! is_array($d) || ! is_array($d['ai'] ?? null) || ! is_string($d['ai']['model'] ?? null)
                || str_starts_with($d['ai']['model'], 'DURG AI language model') || str_starts_with($d['ai']['model'], 'none')) {
                continue;
            }
            $d['ai']['model'] = 'DURG AI language model';
            DB::table('firewall_summaries')->where('id', $row->id)->update(['data' => json_encode($d, JSON_UNESCAPED_SLASHES)]);
        }
    }

    public function down(): void
    {
    }
};
