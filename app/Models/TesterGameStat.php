<?php

namespace App\Models;

use Database\Factories\TesterGameStatFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One tester's activity in one KadiApi game on one day (Africa/Nairobi), as last fetched by the hourly payout run.
 */
class TesterGameStat extends Model
{
    /** @use HasFactory<TesterGameStatFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'date',
        'game_code',
        'game_name',
        'rounds',
        'stake',
        'payout',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'rounds' => 'integer',
            'stake' => 'decimal:2',
            'payout' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Store the per-game figures KadiApi returned for a tester and day, replacing earlier figures for that day.
     *
     * @param  list<array{code: string, name: string, rounds: int, stake: float|int, payout: float|int|null}>  $games
     */
    public static function record(User $tester, string $date, array $games): void
    {
        $rows = array_map(fn (array $game): array => [
            'user_id' => $tester->id,
            'date' => $date,
            'game_code' => $game['code'],
            'game_name' => $game['name'],
            'rounds' => (int) $game['rounds'],
            'stake' => (float) ($game['stake'] ?? 0),
            'payout' => $game['payout'] === null ? null : (float) $game['payout'],
            'created_at' => now(),
            'updated_at' => now(),
        ], $games);

        static::query()->upsert($rows, ['user_id', 'date', 'game_code'], ['game_name', 'rounds', 'stake', 'payout', 'updated_at']);
    }
}
