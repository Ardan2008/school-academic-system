<?php

namespace App\Console\Commands;

use App\Support\Kelas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only preflight report for data affected by pending schedule migrations. */
class AuditPendingMigrationsCommand extends Command
{
    protected $signature = 'db:audit-pending-migrations';

    protected $description = 'Tampilkan laporan baca-saja untuk pemetaan data sebelum migrasi jadwal.';

    public function handle(): int
    {
        $connection = DB::connection();

        if ($connection->getDriverName() === 'mysql') {
            $connection->statement('SET TRANSACTION READ ONLY');
        }

        $connection->beginTransaction();

        try {
            $report = [
                'connection' => [
                    'driver' => $connection->getDriverName(),
                    'database' => $connection->getDatabaseName(),
                ],
                'it_help_replies' => $this->replyReport(),
                'jadwal_period' => $this->periodReport(),
                'penugasan_mengajar' => $this->assignmentReport(),
                'ruangan' => $this->roomReport(),
            ];

            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } finally {
            $connection->rollBack();
        }
    }

    private function replyReport(): array
    {
        if (! Schema::hasTable('it_help_replies')) {
            return ['table_exists' => false, 'table' => 'it_help_replies'];
        }

        $column = collect(Schema::getColumns('it_help_replies'))->firstWhere('name', 'user_id');
        $foreign = collect(Schema::getForeignKeys('it_help_replies'))
            ->first(fn (array $key): bool => ($key['columns'] ?? []) === ['user_id']);

        $hasUserId = Schema::hasColumn('it_help_replies', 'user_id');
        $orphanIds = $hasUserId
            ? DB::table('it_help_replies as replies')
                ->leftJoin('users', 'users.id', '=', 'replies.user_id')
                ->whereNotNull('replies.user_id')
                ->whereNull('users.id')
                ->orderBy('replies.id')
                ->pluck('replies.id')
                ->all()
            : [];

        return [
            'table_exists' => true,
            'missing_required_columns' => array_values(array_filter(
                ['it_help_request_id', 'user_id', 'pesan', 'status_pengiriman'],
                fn (string $name): bool => ! Schema::hasColumn('it_help_replies', $name)
            )),
            'user_id_nullable' => $column['nullable'] ?? null,
            'user_id_foreign_key' => $foreign,
            'rows' => DB::table('it_help_replies')->count(),
            'null_user_ids' => $hasUserId ? DB::table('it_help_replies')->whereNull('user_id')->count() : null,
            'orphan_reply_ids' => $orphanIds,
        ];
    }

    private function periodReport(): array
    {
        $count = DB::table('jadwal')->count();
        $hasYear = Schema::hasColumn('jadwal', 'tahun_ajaran');
        $hasSemester = Schema::hasColumn('jadwal', 'semester');

        if (! $hasYear || ! $hasSemester) {
            return [
                'table' => 'jadwal',
                'rows' => $count,
                'period_columns_present' => ['tahun_ajaran' => $hasYear, 'semester' => $hasSemester],
                'rows_requiring_admin_period_decision' => $count,
                'jadwal_ids' => DB::table('jadwal')->orderBy('id')->pluck('id')->all(),
                'note' => 'created_at is not treated as proof of an academic period.',
            ];
        }

        $pending = DB::table('jadwal')
            ->whereNull('tahun_ajaran')
            ->orWhereNull('semester')
            ->orderBy('id')
            ->get(['id', 'tahun_ajaran', 'semester']);

        return [
            'table' => 'jadwal',
            'rows' => $count,
            'rows_requiring_admin_period_decision' => $pending->count(),
            'unassigned_rows' => $pending,
            'note' => 'No period is inferred from created_at.',
        ];
    }

    private function assignmentReport(): array
    {
        $subjects = DB::table('mata_pelajaran')->get(['id', 'nama'])
            ->groupBy(fn ($row): string => mb_strtolower(trim((string) $row->nama)));
        $classes = DB::table('kelas')->get(['id', 'kelas', 'jurusan'])
            ->groupBy(fn ($row): string => mb_strtolower(trim((string) $row->jurusan)).'|'.Kelas::normalize((string) $row->kelas));

        $ambiguousSubjects = $subjects->filter(fn ($rows): bool => $rows->count() > 1)->keys()->values();
        $ambiguousClasses = $classes->filter(fn ($rows): bool => $rows->count() > 1)->keys()->values();
        $subjectIds = $subjects->filter(fn ($rows): bool => $rows->count() === 1)
            ->map(fn ($rows): int => (int) $rows->first()->id);
        $classIds = $classes->filter(fn ($rows): bool => $rows->count() === 1)
            ->map(fn ($rows): int => (int) $rows->first()->id);

        $unmappedTeachers = [];
        $unmappedSchedules = [];
        $candidateAssignments = [];

        DB::table('users')->where('role', 'guru')->orderBy('id')->chunkById(100, function ($teachers) use ($subjectIds, $classIds, $ambiguousSubjects, $ambiguousClasses, &$unmappedTeachers, &$unmappedSchedules, &$candidateAssignments): void {
            foreach ($teachers as $teacher) {
                $teacherSubjects = [];
                foreach (explode(',', (string) $teacher->mata_pelajaran) as $name) {
                    $key = mb_strtolower(trim($name));
                    if ($key === '') {
                        continue;
                    }
                    if ($ambiguousSubjects->contains($key) || ! $subjectIds->has($key)) {
                        $unmappedTeachers[] = ['user_id' => (int) $teacher->id, 'subject_key' => $key];
                        continue;
                    }
                    $teacherSubjects[] = $subjectIds->get($key);
                }

                foreach (DB::table('jadwal')->where('guru_id', $teacher->id)->get(['id', 'mata_pelajaran_id', 'kelas', 'jurusan']) as $schedule) {
                    $classKey = mb_strtolower(trim((string) $schedule->jurusan)).'|'.Kelas::normalize((string) $schedule->kelas);
                    $reason = null;
                    if (! in_array((int) $schedule->mata_pelajaran_id, $teacherSubjects, true)) {
                        $reason = 'jadwal subject not present in teacher profile';
                    } elseif ($ambiguousClasses->contains($classKey)) {
                        $reason = 'ambiguous class and department key';
                    } elseif (! $classIds->has($classKey)) {
                        $reason = 'class and department key not found';
                    }

                    if ($reason !== null) {
                        $unmappedSchedules[] = ['jadwal_id' => (int) $schedule->id, 'user_id' => (int) $teacher->id, 'reason' => $reason];
                        continue;
                    }

                    $candidateAssignments[$teacher->id.'|'.$schedule->mata_pelajaran_id.'|'.$classIds->get($classKey)] = true;
                }
            }
        });

        return [
            'source_tables' => ['users.mata_pelajaran', 'jadwal', 'mata_pelajaran', 'kelas'],
            'relation_table_exists' => Schema::hasTable('penugasan_mengajar'),
            'distinct_assignments_mappable' => count($candidateAssignments),
            'unmapped_teacher_subjects' => array_map(fn (array $item): array => $item + ['table' => 'users', 'column' => 'mata_pelajaran'], $unmappedTeachers),
            'unmapped_schedule_rows' => array_map(fn (array $item): array => $item + ['table' => 'jadwal', 'columns' => ['guru_id', 'mata_pelajaran_id', 'kelas', 'jurusan']], $unmappedSchedules),
            'ambiguous_subject_keys' => $ambiguousSubjects->values(),
            'ambiguous_class_keys' => $ambiguousClasses->values(),
        ];
    }

    private function roomReport(): array
    {
        $columns = ['id', 'ruang'];
        if (Schema::hasColumn('jadwal', 'room_id')) {
            $columns[] = 'room_id';
        }

        $rows = DB::table('jadwal')->select($columns)->orderBy('id')->get();
        $legacyGroups = [];
        foreach ($rows as $row) {
            if ($row->ruang === null || trim((string) $row->ruang) === '') {
                continue;
            }
            $key = mb_strtolower((string) preg_replace('/\s+/u', ' ', trim((string) $row->ruang)));
            $legacyGroups[$key]['labels'][] = (string) $row->ruang;
            $legacyGroups[$key]['jadwal_ids'][] = (int) $row->id;
        }

        $variants = [];
        foreach ($legacyGroups as $key => $group) {
            $labels = array_values(array_unique($group['labels']));
            if (count($labels) > 1) {
                $variants[] = ['normalized_key' => $key, 'labels' => $labels, 'jadwal_ids' => $group['jadwal_ids']];
            }
        }

        $orphanLinks = [];
        if (Schema::hasColumn('jadwal', 'room_id') && Schema::hasTable('ruangan')) {
            $orphanLinks = DB::table('jadwal as j')->leftJoin('ruangan as r', 'r.id', '=', 'j.room_id')
                ->whereNotNull('j.room_id')->whereNull('r.id')->orderBy('j.id')->pluck('j.id')->all();
        }

        return [
            'source_table' => 'jadwal',
            'legacy_column' => 'ruang',
            'relation_column_present' => Schema::hasColumn('jadwal', 'room_id'),
            'legacy_schedule_rows' => array_sum(array_map(fn (array $group): int => count($group['jadwal_ids']), $legacyGroups)),
            'normalized_room_names' => count($legacyGroups),
            'case_or_whitespace_variants' => $variants,
            'existing_room_master_rows' => Schema::hasTable('ruangan') ? DB::table('ruangan')->count() : 0,
            'existing_room_id_links' => Schema::hasColumn('jadwal', 'room_id') ? DB::table('jadwal')->whereNotNull('room_id')->count() : 0,
            'orphan_room_schedule_ids' => $orphanLinks,
        ];
    }
}
