<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $meetings = DB::table('meetings')
            ->whereNotNull('approver_id')
            ->select(['id', 'approver_id', 'created_by'])
            ->orderBy('id')
            ->get();

        foreach ($meetings as $meeting) {
            $exists = DB::table('meeting_approvals')
                ->where('meeting_id', $meeting->id)
                ->where('user_id', $meeting->approver_id)
                ->exists();

            if ($exists) {
                continue;
            }

            $signature = DB::table('meeting_signatures')
                ->where('meeting_id', $meeting->id)
                ->where('role', 'approver')
                ->first();

            $name = DB::table('users')->where('id', $meeting->approver_id)->value('name') ?? 'Approver';
            $now = now();

            DB::table('meeting_approvals')->insert([
                'meeting_id' => $meeting->id,
                'user_id' => $meeting->approver_id,
                'name' => $name,
                'stage' => 1,
                'status' => $signature ? 'approved' : 'pending',
                'reason' => null,
                'responded_at' => $signature?->signed_at,
                'signature_path' => $signature?->signature_path,
                'signature_original_name' => $signature?->original_name,
                'signed_at' => $signature?->signed_at,
                'created_by' => $meeting->created_by,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Data backfill tidak dihapus otomatis agar riwayat approval tetap aman.
    }
};
