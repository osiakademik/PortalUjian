<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\Participant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RankingService
{
    public const FINALIZED_STATUSES = ['submitted', 'auto_submitted', 'force_finished'];

    /**
     * Compute per-exam competition ranks (1, 2, 2, 4) and per-city ranks independent of display filters.
     *
     * @return array<int, array{rank: int, city_rank: int, duration_seconds: int, award: string|null}>
     */
    public function getRankMap(Exam $exam): array
    {
        return Cache::remember("exam:{$exam->id}:rank_map", 30, function () use ($exam): array {
            $rows = DB::table('exam_sessions as es')
                ->join('participants as p', 'p.id', '=', 'es.participant_id')
                ->where('es.exam_id', $exam->id)
                ->whereIn('es.status', self::FINALIZED_STATUSES)
                ->get([
                    'es.id',
                    'es.score',
                    'es.correct_count',
                    'es.started_at',
                    'es.submitted_at',
                    'p.kabupaten_kota',
                ])
                ->map(function ($r): array {
                    $started = $r->started_at ? Carbon::parse($r->started_at)->timestamp : 0;
                    $submitted = $r->submitted_at ? Carbon::parse($r->submitted_at)->timestamp : 0;
                    $duration = max(0, $submitted - $started);

                    return [
                        'id' => (int) $r->id,
                        'score' => (float) ($r->score ?? 0),
                        'correct_count' => (int) ($r->correct_count ?? 0),
                        'duration_seconds' => $duration,
                        'submitted_ts' => $submitted,
                        'kabupaten_kota' => trim((string) $r->kabupaten_kota),
                    ];
                })
                ->all();

            $tieBreak = config('osia.ranking.tie_break', ['score_desc', 'correct_desc', 'duration_asc', 'submitted_at_asc']);

            usort($rows, fn (array $a, array $b) => $this->compareRows($a, $b, $tieBreak));

            $awards = config('osia.awards', []);
            $map = [];

            $prevKey = null;
            $currentRank = 0;
            $cityCounters = [];

            foreach ($rows as $index => $row) {
                $tieKey = $this->buildTieKey($row, $tieBreak);
                if ($tieKey !== $prevKey) {
                    $currentRank = $index + 1;
                    $prevKey = $tieKey;
                }

                $city = $row['kabupaten_kota'] !== '' ? $row['kabupaten_kota'] : '-';
                if (! isset($cityCounters[$city])) {
                    $cityCounters[$city] = ['count' => 0, 'rank' => 0, 'prev' => null];
                }
                $cityCounters[$city]['count']++;
                if ($tieKey !== $cityCounters[$city]['prev']) {
                    $cityCounters[$city]['rank'] = $cityCounters[$city]['count'];
                    $cityCounters[$city]['prev'] = $tieKey;
                }

                $map[$row['id']] = [
                    'rank' => $currentRank,
                    'city_rank' => $cityCounters[$city]['rank'],
                    'duration_seconds' => $row['duration_seconds'],
                    'award' => $this->resolveAward($currentRank, $awards),
                ];
            }

            return $map;
        });
    }

    public function invalidateExam(int $examId): void
    {
        Cache::forget("exam:{$examId}:rank_map");
        Cache::forget("exam:{$examId}:result_stats");
    }

    public function getAbsentParticipantsQuery(Exam $exam): Builder
    {
        return Participant::query()
            ->where('event_slug', $exam->event_slug)
            ->whereRaw('LOWER(TRIM(jenjang)) = ?', [mb_strtolower(trim((string) $exam->jenjang))])
            ->whereRaw('LOWER(TRIM(bidang_lomba)) = ?', [mb_strtolower(trim((string) $exam->bidang_lomba))])
            ->whereDoesntHave('examSessions', fn (Builder $q) => $q->where('exam_id', $exam->id));
    }

    /**
     * @return array{registered: int, attended: int, in_progress: int, absent: int, avg: float|null, max: float|null, min: float|null, median: float|null, distribution: array<string, int>}
     */
    public function getExamStatistics(Exam $exam): array
    {
        return Cache::remember("exam:{$exam->id}:result_stats", 30, function () use ($exam): array {
            $registered = Participant::query()
                ->where('event_slug', $exam->event_slug)
                ->whereRaw('LOWER(TRIM(jenjang)) = ?', [mb_strtolower(trim((string) $exam->jenjang))])
                ->whereRaw('LOWER(TRIM(bidang_lomba)) = ?', [mb_strtolower(trim((string) $exam->bidang_lomba))])
                ->count();

            $agg = DB::table('exam_sessions')
                ->where('exam_id', $exam->id)
                ->selectRaw("SUM(CASE WHEN status IN ('submitted', 'auto_submitted', 'force_finished') THEN 1 ELSE 0 END) as attended")
                ->selectRaw("SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress")
                ->selectRaw("AVG(CASE WHEN status IN ('submitted', 'auto_submitted', 'force_finished') THEN score END) as avg_score")
                ->selectRaw("MAX(CASE WHEN status IN ('submitted', 'auto_submitted', 'force_finished') THEN score END) as max_score")
                ->selectRaw("MIN(CASE WHEN status IN ('submitted', 'auto_submitted', 'force_finished') THEN score END) as min_score")
                ->first();

            $attended = (int) ($agg->attended ?? 0);
            $inProgress = (int) ($agg->in_progress ?? 0);
            $absent = max(0, $registered - $attended - $inProgress);

            $scores = DB::table('exam_sessions')
                ->where('exam_id', $exam->id)
                ->whereIn('status', self::FINALIZED_STATUSES)
                ->whereNotNull('score')
                ->orderBy('score')
                ->pluck('score')
                ->map(fn ($v) => (float) $v)
                ->values()
                ->all();

            $median = null;
            $count = count($scores);
            if ($count > 0) {
                $mid = intdiv($count, 2);
                $median = ($count % 2 === 1)
                    ? $scores[$mid]
                    : round(($scores[$mid - 1] + $scores[$mid]) / 2, 2);
            }

            $distribution = [];
            foreach ($scores as $s) {
                $low = (int) (floor($s / 10) * 10);
                $high = $low + 9;
                $bucket = "{$low} s/d {$high}";
                $distribution[$bucket] = ($distribution[$bucket] ?? 0) + 1;
            }

            return [
                'registered' => $registered,
                'attended' => $attended,
                'in_progress' => $inProgress,
                'absent' => $absent,
                'avg' => $agg->avg_score !== null ? round((float) $agg->avg_score, 2) : null,
                'max' => $agg->max_score !== null ? round((float) $agg->max_score, 2) : null,
                'min' => $agg->min_score !== null ? round((float) $agg->min_score, 2) : null,
                'median' => $median,
                'distribution' => $distribution,
            ];
        });
    }

    public static function formatDuration(int $seconds): string
    {
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return sprintf('%02d:%02d:%02d', $h, $m, $s);
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @param  array<int, string>  $tieBreak
     */
    private function compareRows(array $a, array $b, array $tieBreak): int
    {
        foreach ($tieBreak as $rule) {
            $cmp = match ($rule) {
                'score_desc' => $b['score'] <=> $a['score'],
                'correct_desc' => $b['correct_count'] <=> $a['correct_count'],
                'duration_asc' => $a['duration_seconds'] <=> $b['duration_seconds'],
                'submitted_at_asc' => $a['submitted_ts'] <=> $b['submitted_ts'],
                default => 0,
            };
            if ($cmp !== 0) {
                return $cmp;
            }
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $tieBreak
     */
    private function buildTieKey(array $row, array $tieBreak): string
    {
        $parts = [];
        foreach ($tieBreak as $rule) {
            $parts[] = match ($rule) {
                'score_desc' => number_format($row['score'], 2, '.', ''),
                'correct_desc' => (string) $row['correct_count'],
                'duration_asc' => (string) $row['duration_seconds'],
                'submitted_at_asc' => (string) $row['submitted_ts'],
                default => '0',
            };
        }

        return implode('|', $parts);
    }

    /**
     * @param  array<int, array{label?: string, max_rank?: int}>  $awards
     */
    private function resolveAward(int $rank, array $awards): ?string
    {
        foreach ($awards as $award) {
            $max = (int) ($award['max_rank'] ?? 0);
            if ($max > 0 && $rank <= $max && ! empty($award['label'])) {
                return (string) $award['label'];
            }
        }

        return null;
    }
}
