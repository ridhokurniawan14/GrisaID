<?php

namespace App\Support;

/**
 * Penyusun jadwal otomatis (tanpa ketergantungan Laravel; murni array agar bisa diuji).
 *
 * Masalah: tiap penugasan (kelas+mapel+guru) dipecah jadi blok jam berturut-turut. Tiap blok harus ditempatkan di hari/jam
 * sehingga (keras) kelas dan guru tidak bentrok, blok tidak melewati istirahat, guru tidak di hari libur/melebihi jam harian,
 * dan satu penugasan hanya satu blok per hari; (lunak) jadwal rapat tanpa jam kosong, guru mengajar di sedikit hari,
 * blok sama tersebar antar hari, mapel berat di pagi.
 * Metode: penempatan serakah + perbaikan iteratif (blok yang menghalangi dikeluarkan lalu ditempatkan ulang, dengan tabu sementara).
 */
final class ScheduleSolver
{
    /** @var array<int, list<int>> hari => panjang tiap segmen jam pelajaran (dipisah istirahat) */
    private array $segments;
    /** @var array<int, int> hari => jumlah jam pelajaran */
    private array $count = [];
    /** @var array<int, array<int, int>> hari => posisi => indeks awal segmen */
    private array $segStart = [];
    /** @var array<int, array<int, int>> hari => posisi => indeks akhir segmen (eksklusif) */
    private array $segEnd = [];

    private array $cls = [];   // [kelas][hari][pos] => id blok | -1 kosong | -2 terkunci
    private array $tch = [];   // [guru][hari][pos]
    private array $tchX = [];  // [guru][hari][pos] => blok kedua (mengajar 2 kelas bersamaan, hanya mapel 'par')
    private array $blocks = []; // id => [a, len, day, start, class, teacher, heavy]
    private array $aDay = [];  // [penugasan][hari] => jumlah blok
    private array $clsDay = []; // [kelas][hari] => jumlah jam terisi
    private array $tchDay = []; // [guru][hari] => jumlah jam terisi
    private array $lastEvict = [];
    private int $iter = 0;

    /**
     * @param  array<int, list<int>>  $days  hari ISO => panjang segmen, mis. [1 => [4,2,5], 5 => [4,2,1]]
     * @param  array<int|string, array{class: int|string, teacher: int|string, blocks: list<int>, heavy?: bool, hours_done?: int}>  $assignments
     * @param  array<int|string, array{off?: list<int>, max?: ?int}>  $rules  per guru
     * @param  list<array{0: int|string, 1: int|string, 2: int, 3: int}>  $fixed  [kelas, guru, hari, pos] sel terisi yang tidak boleh diubah
     */
    public function __construct(private array $days, private array $assignments, private array $rules = [], private array $fixed = [])
    {
        $this->segments = $days;

        foreach ($days as $d => $segs) {
            $p = 0;
            foreach ($segs as $len) {
                for ($i = 0; $i < $len; $i++) {
                    $this->segStart[$d][$p + $i] = $p;
                    $this->segEnd[$d][$p + $i] = $p + $len;
                }
                $p += $len;
            }
            $this->count[$d] = $p;
        }
    }

    /** @return array{placements: list<array{0: int|string, 1: int, 2: int, 3: int}>, unplaced: list<array{0: int|string, 1: int}>, iterations: int, complete: bool} */
    public function solve(int $seed = 1, float $timeLimit = 15.0): array
    {
        mt_srand($seed);
        $t0 = microtime(true);
        $best = null;
        $bestUnplaced = PHP_INT_MAX;
        $round = 0;

        do {
            $this->reset();
            $res = $this->run($t0 + $timeLimit, $round++);

            if (count($res['unplaced']) < $bestUnplaced) {
                $best = $res;
                $bestUnplaced = count($res['unplaced']);
            }
        } while ($bestUnplaced > 0 && microtime(true) < $t0 + $timeLimit && $round < 6);

        $best['iterations'] = $this->iter;
        $best['complete'] = $bestUnplaced === 0;

        return $best;
    }

    private function reset(): void
    {
        $this->cls = $this->tch = $this->tchX = $this->aDay = $this->clsDay = $this->tchDay = $this->lastEvict = [];
        $this->blocks = [];

        foreach ($this->fixed as [$c, $t, $d, $p]) {
            $this->cls[$c][$d][$p] = -2;
            $this->tch[$t][$d][$p] = -2;
            $this->clsDay[$c][$d] = ($this->clsDay[$c][$d] ?? 0) + 1;
            $this->tchDay[$t][$d] = ($this->tchDay[$t][$d] ?? 0) + 1;
        }

        $id = 0;
        foreach ($this->assignments as $a => $as) {
            foreach ($as['blocks'] as $len) {
                $this->blocks[$id++] = ['a' => $a, 'len' => (int) $len, 'day' => null, 'start' => null, 'class' => $as['class'], 'teacher' => $as['teacher'], 'heavy' => (bool) ($as['heavy'] ?? false), 'par' => $as['par'] ?? null];
            }
        }
    }

    /** @return array{placements: list<array>, unplaced: list<array>} */
    private function run(float $deadline, int $round): array
    {
        // Beban guru: guru yang mengajar paling banyak jam dikerjakan lebih dulu (paling sulit).
        $load = [];
        foreach ($this->blocks as $b) {
            $load[$b['teacher']] = ($load[$b['teacher']] ?? 0) + $b['len'];
        }

        $queue = array_keys($this->blocks);
        usort($queue, function (int $x, int $y) use ($load): int {
            $bx = $this->blocks[$x];
            $by = $this->blocks[$y];

            return [$by['len'], $load[$by['teacher']], mt_rand()] <=> [$bx['len'], $load[$bx['teacher']], mt_rand()];
        });

        $bestQ = PHP_INT_MAX;
        $bestSnap = [];
        $maxIter = 60000;
        $local = 0;

        while ($queue && $local < $maxIter) {
            $this->iter++;
            $local++;

            if (($local & 255) === 0 && microtime(true) > $deadline) {
                break;
            }

            // ambil dari kepala antrean, kadang acak agar tidak terjebak siklus
            $k = (mt_rand(0, 9) === 0 && count($queue) > 1) ? mt_rand(0, count($queue) - 1) : 0;
            $bid = array_splice($queue, $k, 1)[0];
            [$cand, $evict] = $this->choose($bid);

            if ($cand === null) {
                // tidak ada tempat yang sah sama sekali (mis. guru libur semua hari): tidak dapat ditempatkan
                $this->lastEvict[$bid] = $this->iter;
                continue;
            }

            foreach ($evict as $e) {
                $this->unplace($e);
                $this->lastEvict[$e] = $this->iter;
                $queue[] = $e;
            }
            $this->place($bid, $cand[0], $cand[1]);

            if (count($queue) < $bestQ) {
                $bestQ = count($queue);
                $bestSnap = $this->snapshot();
            }
        }

        $placed = $queue ? $bestSnap : $this->snapshot();
        $placedIds = array_column($placed, 4);
        $unplaced = [];

        foreach ($this->blocks as $id => $b) {
            if (! in_array($id, $placedIds, true)) {
                $unplaced[] = [$b['a'], $b['len']];
            }
        }

        return ['placements' => array_map(fn (array $p): array => [$p[0], $p[1], $p[2], $p[3]], $placed), 'unplaced' => $unplaced];
    }

    /** @return list<array{0: int|string, 1: int, 2: int, 3: int, 4: int}> [penugasan, hari, mulai, panjang, idBlok] */
    private function snapshot(): array
    {
        $out = [];
        foreach ($this->blocks as $id => $b) {
            if ($b['day'] !== null) {
                $out[] = [$b['a'], $b['day'], $b['start'], $b['len'], $id];
            }
        }

        return $out;
    }

    /** @return array{0: ?array{0: int, 1: int}, 1: list<int>} [hari, mulai] terbaik + blok yang harus dikeluarkan */
    private function choose(int $bid): array
    {
        $b = $this->blocks[$bid];
        $best = null;
        $bestCost = INF;
        $bestEvict = [];
        $rule = $this->rules[$b['teacher']] ?? [];
        $off = $rule['off'] ?? [];
        $max = $rule['max'] ?? null;
        $nBlocks = count($this->assignments[$b['a']]['blocks']);

        foreach ($this->days as $d => $segs) {
            if (in_array($d, $off, true)) {
                continue;
            }
            if ($max !== null && ($this->tchDay[$b['teacher']][$d] ?? 0) + $b['len'] > $max) {
                continue;
            }
            // satu penugasan satu blok per hari (kecuali blok lebih banyak dari jumlah hari)
            if (($this->aDay[$b['a']][$d] ?? 0) > 0 && $nBlocks <= count($this->days)) {
                continue;
            }

            for ($s = 0; $s + $b['len'] <= $this->count[$d]; $s++) {
                if ($this->segEnd[$d][$s] < $s + $b['len']) {
                    continue; // melewati istirahat
                }

                $evict = [];
                $blocked = false;

                for ($i = $s; $i < $s + $b['len']; $i++) {
                    $x = $this->cls[$b['class']][$d][$i] ?? -1;
                    $y = $this->tch[$b['teacher']][$d][$i] ?? -1;
                    if ($x === -2 || $y === -2) {
                        $blocked = true;
                        break;
                    }
                    if ($x >= 0) {
                        $evict[$x] = true;
                    }
                    if ($y >= 0) {
                        $x2 = $this->tchX[$b['teacher']][$d][$i] ?? -1;
                        $shared = $b['par'] !== null && $this->blocks[$y]['par'] === $b['par'] && $x2 === -1;

                        if (! $shared) {
                            $evict[$y] = true;
                            if ($x2 >= 0) {
                                $evict[$x2] = true;
                            }
                        }
                    }
                }

                if ($blocked) {
                    continue;
                }

                $cost = count($evict) * 10 + $this->soft($b, $d, $s);
                foreach ($evict as $e => $_) {
                    if (isset($this->lastEvict[$e]) && $this->iter - $this->lastEvict[$e] < 40) {
                        $cost += 14; // tabu lunak: hindari mengeluarkan blok yang baru saja dikeluarkan
                    }
                }
                $cost += mt_rand(0, 100) / 100;

                if ($cost < $bestCost) {
                    $bestCost = $cost;
                    $best = [$d, $s];
                    $bestEvict = array_keys($evict);
                }
            }
        }

        return [$best, $bestEvict];
    }

    private function soft(array $b, int $d, int $s): float
    {
        $c = $b['class'];
        $t = $b['teacher'];
        $e = $s + $b['len'];
        $score = $s * ($b['heavy'] ? 0.35 : 0.12);

        // kelas rapat: hari sudah berisi → dekat/menempel; hari kosong → mulai dari jam pertama
        if (($this->clsDay[$c][$d] ?? 0) > 0) {
            $adj = (($this->cls[$c][$d][$s - 1] ?? -1) !== -1 && ($this->segStart[$d][$s - 1] ?? -9) === $this->segStart[$d][$s])
                || (($this->cls[$c][$d][$e] ?? -1) !== -1);
            $score += $adj ? 0 : 3.0;
        } else {
            $score += $s * 0.5;
        }

        // guru mengajar di sedikit hari & tanpa jam kosong
        if (($this->tchDay[$t][$d] ?? 0) > 0) {
            $adj = (($this->tch[$t][$d][$s - 1] ?? -1) !== -1) || (($this->tch[$t][$d][$e] ?? -1) !== -1);
            $score += $adj ? 0 : 1.2;
        } else {
            $score += 1.6;
        }

        // mapel yang boleh paralel (mis. PJOK): lebih disukai bergabung dengan kelas lain yang sedang diajar guru yang sama
        if ($b['par'] !== null) {
            for ($i = $s; $i < $e; $i++) {
                if (($this->tch[$t][$d][$i] ?? -1) >= 0) {
                    $score -= 1.5;
                }
            }
        }

        // blok dari penugasan yang sama jangan di hari bersebelahan
        foreach ([$d - 1, $d + 1] as $dd) {
            if (($this->aDay[$b['a']][$dd] ?? 0) > 0) {
                $score += 2.0;
            }
        }

        return $score;
    }

    private function place(int $bid, int $d, int $s): void
    {
        $b = &$this->blocks[$bid];
        $b['day'] = $d;
        $b['start'] = $s;

        for ($i = $s; $i < $s + $b['len']; $i++) {
            $this->cls[$b['class']][$d][$i] = $bid;
            if (($this->tch[$b['teacher']][$d][$i] ?? -1) >= 0) {
                $this->tchX[$b['teacher']][$d][$i] = $bid; // bergabung (jam guru tidak bertambah)
            } else {
                $this->tch[$b['teacher']][$d][$i] = $bid;
                $this->tchDay[$b['teacher']][$d] = ($this->tchDay[$b['teacher']][$d] ?? 0) + 1;
            }
        }

        $this->aDay[$b['a']][$d] = ($this->aDay[$b['a']][$d] ?? 0) + 1;
        $this->clsDay[$b['class']][$d] = ($this->clsDay[$b['class']][$d] ?? 0) + $b['len'];
    }

    private function unplace(int $bid): void
    {
        $b = &$this->blocks[$bid];

        if ($b['day'] === null) {
            return;
        }

        $d = $b['day'];
        for ($i = $b['start']; $i < $b['start'] + $b['len']; $i++) {
            $this->cls[$b['class']][$d][$i] = -1;
            $t = $b['teacher'];

            if (($this->tch[$t][$d][$i] ?? -1) === $bid) {
                $next = $this->tchX[$t][$d][$i] ?? -1;
                $this->tch[$t][$d][$i] = $next;
                $this->tchX[$t][$d][$i] = -1;
                if ($next === -1) {
                    $this->tchDay[$t][$d]--;
                }
            } elseif (($this->tchX[$t][$d][$i] ?? -1) === $bid) {
                $this->tchX[$t][$d][$i] = -1;
            }
        }

        $this->aDay[$b['a']][$d]--;
        $this->clsDay[$b['class']][$d] -= $b['len'];
        $b['day'] = $b['start'] = null;
    }

    /** Pecah jam per minggu menjadi blok. Pola eksplisit "2+2+1" diutamakan; otomatis: ≤4 jam→ 1 blok bila ≤3 / 2+2 bila 4; lebih besar → 3,3,… sisa. @return list<int> */
    public static function splitHours(int $hours, ?string $pattern = null): array
    {
        if ($pattern !== null && preg_match('/^\d+(\+\d+)*$/', trim($pattern)) === 1) {
            $parts = array_map('intval', explode('+', trim($pattern)));

            if (array_sum($parts) === $hours && min($parts) >= 1) {
                return $parts;
            }
        }

        $out = [];
        $h = max(1, $hours);

        while ($h > 4) {
            $out[] = 3;
            $h -= 3;
        }

        if ($h === 4) {
            return array_merge($out, [2, 2]);
        }

        $out[] = $h;

        return $out;
    }
}
