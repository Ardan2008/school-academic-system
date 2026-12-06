<?php

namespace Tests\Unit;

use App\Models\Tugas;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TugasDeadlineTimezoneTest extends TestCase
{
    public function test_deadline_datetime_disimpan_dan_dibaca_sebagai_waktu_wib(): void
    {
        $contoh = [
            '2026-12-03 23:59:00',
            '2026-12-04 00:00:00',
            '2026-12-04 06:59:00',
            '2027-01-01 00:15:00',
            '2027-02-01 12:30:00',
        ];

        foreach ($contoh as $datetime) {
            $tugas = new Tugas;
            $tugas->deadline = $datetime;

            $this->assertSame($datetime, $tugas->getAttributes()['deadline']);
            $this->assertSame('Asia/Jakarta', $tugas->deadline->timezoneName);
            $this->assertSame(
                Carbon::parse($datetime, 'Asia/Jakarta')->timestamp,
                $tugas->deadline->timestamp,
            );

            $dibacaDariDatabase = new Tugas;
            $dibacaDariDatabase->setRawAttributes(['deadline' => $datetime]);

            $this->assertSame($datetime, $dibacaDariDatabase->deadline->format('Y-m-d H:i:s'));
            $this->assertSame('Asia/Jakarta', $dibacaDariDatabase->deadline->timezoneName);
        }
    }
}
