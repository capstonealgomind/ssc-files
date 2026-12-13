<?php

namespace App\Support;

use Illuminate\Support\Collection;

final class PositionWinners
{
    public static function tiedPositions(array $positions): array
    {
        return collect($positions)
            ->filter(fn (array $position) => ($position['seats'] ?? 1) === 2
                && collect($position['candidates'])->where('votes', '>', 0)->count() > 2
                && self::fromStandings($position)->count() < 2)
            ->pluck('name')
            ->all();
    }

    public static function fromStandings(array $position): Collection
    {
        $candidates = collect($position['candidates'])->filter(fn (array $candidate) => $candidate['votes'] > 0);
        $seats = $position['seats'] ?? 1;

        if ($seats === 1) {
            return $candidates->filter(fn (array $candidate) => ($candidate['show_trophy'] ?? false) || ($candidate['is_leader'] ?? false))->take(1);
        }

        $ranked = $candidates->sortByDesc('votes')->values();
        $cutoff = $ranked->get($seats - 1)['votes'] ?? null;

        // A tie across the last seat cannot be resolved from the vote totals alone.
        if ($cutoff !== null && ($ranked->get($seats)['votes'] ?? null) === $cutoff) {
            return $ranked->filter(fn (array $candidate) => $candidate['votes'] > $cutoff);
        }

        return $ranked->take($seats);
    }
}
