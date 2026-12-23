<?php

namespace App\Console\Commands;

use App\Enums\Division;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Create KUDETAH Bowling (Wed 23 Dec 2026) from the organisers' mockup
 * (KUDETAH Skor Bowling v32) and place its squads.
 *
 * A name goes onto the roster member it belongs to only when it matches
 * exactly one member on whole words and that member matches no other name on
 * the sheet, as with tournaments:kudeta. Every other name becomes a guest by
 * name, so the whole squad can bowl and be scored tonight; an admin can link a
 * guest to the right roster member later on the setup screen and the scores
 * stay with them.
 *
 * Captains score their team by signing in, so a captain left as a guest can't
 * score until they are linked. The command lists those last.
 *
 * Safe to re-run: an existing tournament keeps its teams, and anyone already in
 * a squad (as a member or as a guest of the same name) is skipped. One made
 * before bowling existed is switched to the bowling format, and a team with no
 * lane gets the sheet's.
 */
class KudetahBowling extends Command
{
    protected $signature = 'tournaments:kudetah-bowling {--dry-run : Report what would change without writing}';

    protected $description = 'Create the KUDETAH Bowling tournament and place its squads';

    private const SLUG = 'kudetah-bowling';

    /** Team => [lane, [[name, L|P], …]], from the mockup's ROSTER and LANES. */
    private const SQUADS = [
        'Team A' => ['1 & 2', [['Aina', 'P'], ['Shannis', 'P'], ['Shu', 'P'], ['Tihani', 'P'], ['Raziq', 'L'], ['Hamirul', 'L'], ['Baizura', 'P'], ['Zaid', 'L']]],
        'Team B' => ['3 & 4', [['Aleen', 'P'], ['Abin', 'L'], ['Syahida', 'P'], ['Amaru', 'L'], ['Syed', 'L'], ['Adawiyah', 'P'], ['Adib', 'L'], ['Arifah', 'P']]],
        'Team C' => ['5 & 6', [['Afiqah', 'P'], ['Piqah', 'P'], ['Razi', 'L'], ['Mior', 'L'], ['Afham', 'L'], ['Hazimah', 'P'], ['Aisyah', 'P'], ['Syazwan', 'L']]],
        'Team D' => ['7 & 8', [['Zati', 'P'], ['Peja', 'L'], ['Amirul', 'L'], ['Ecah', 'P'], ['Rian', 'L'], ['Eyka', 'P'], ['Nazirul', 'L'], ['Aisyah', 'P']]],
        'Team E' => ['9 & 10', [['Nia', 'P'], ['Shafiqah', 'P'], ['Mas', 'P'], ['Nadiah', 'P'], ['Shahril', 'L'], ['Sufian', 'L'], ['Syahir', 'L'], ['Iman', 'L']]],
        'Team F' => ['11 & 12', [['Hanim', 'P'], ['Farihah', 'P'], ['Irfan', 'L'], ['Iqbal', 'L'], ['Farhan', 'L'], ['Zain', 'L'], ['Zuyyin', 'P'], ['Farah', 'P']]],
        'Team G' => ['13 & 14', [['Puteri', 'P'], ['Izzah', 'P'], ['Fakhrul', 'L'], ['Wan Aqil', 'L'], ['Ezzani', 'P'], ['Asyikin', 'P'], ['Dea', 'P'], ['Allisyah', 'P'], ['Mior Harith', 'L']]],
        'Team H' => ['15 & 16', [['Alia', 'P'], ['Solihin', 'L'], ['Eisya', 'P'], ['Iffat', 'L'], ['Mijie', 'L'], ['Adam', 'L'], ['Dhia', 'P'], ['Eiman', 'L']]],
    ];

    private const CAPTAINS = [
        'Team A' => 'Shannis', 'Team B' => 'Amaru', 'Team C' => 'Mior', 'Team D' => 'Zati',
        'Team E' => 'Nadiah', 'Team F' => 'Farhan', 'Team G' => 'Puteri', 'Team H' => 'Dhia',
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $this->components->info($dryRun ? 'Dry run — nothing will be written.' : 'Setting up KUDETAH Bowling.');

        $tournament = Tournament::firstWhere('slug', self::SLUG);

        if ($tournament) {
            $this->components->twoColumnDetail('Tournament', '<fg=gray>already exists — teams left alone</>');
            $this->upgrade($tournament, $dryRun);
        } elseif ($dryRun) {
            $this->components->twoColumnDetail('Tournament', '<fg=green>would be created</>');
        } else {
            $tournament = $this->createTournament();
            $this->components->twoColumnDetail('Tournament', '<fg=green>created</>');
        }

        [$members, $guests, $guestCaptains] = $this->placeSquads($tournament, $dryRun);

        $this->newLine();
        $this->line("  {$members} placed from the roster, {$guests} as guests".($dryRun ? ' (would be)' : '').'.');

        if ($guestCaptains !== []) {
            $this->newLine();
            $this->components->warn('These captains are guests, so they can\'t sign in to score yet: '.implode(', ', $guestCaptains).'.');
            $this->line('  Link each one to their roster account on the setup screen'.($tournament ? ': '.route('tournaments.setup', $tournament) : '.'));
        }

        if ($tournament) {
            $this->captainSummary($tournament);
        }

        return self::SUCCESS;
    }

    /** A tournament made by hand before bowling existed is a group one, and its teams have no lanes. */
    private function upgrade(Tournament $tournament, bool $dryRun): void
    {
        if (! $tournament->isBowling()) {
            $dryRun || $tournament->update(['format' => 'bowling']);
            $this->components->twoColumnDetail('Format', '<fg=green>'.($dryRun ? 'would switch' : 'switched').' to bowling</>');
        }

        foreach (self::SQUADS as $name => [$lane]) {
            $team = $tournament->teams()->where('name', $name)->first();

            if ($team && blank($team->lane)) {
                $dryRun || $team->update(['lane' => $lane]);
                $this->components->twoColumnDetail("{$name} lane", '<fg=green>'.($dryRun ? 'would set' : 'set')." to {$lane}</>");
            }
        }
    }

    /** Who can score each team once this has run: the thing to check before the first ball. */
    private function captainSummary(Tournament $tournament): void
    {
        $this->newLine();
        $this->line('  <options=bold>Captains on the site</> (only these people can key in scores)');

        $teams = $tournament->teams()->with(['players' => fn ($q) => $q->where('is_captain', true)->with('user')])->orderBy('sort_order')->get();

        foreach ($teams as $team) {
            $names = $team->players->map->displayName();
            $sheet = self::CAPTAINS[$team->name] ?? null;

            $this->components->twoColumnDetail(
                "  {$team->name}".($sheet ? " (sheet: {$sheet})" : ''),
                $names->isEmpty() ? '<fg=red>no captain — only admins can score</>' : $names->implode(', ')
            );
        }
    }

    private function createTournament(): Tournament
    {
        return DB::transaction(function () {
            $tournament = Tournament::create([
                'name' => 'KUDETAH Bowling',
                'slug' => self::SLUG,
                'format' => 'bowling',
                'starts_at' => '2026-12-23 20:00:00',
                'location' => 'Lite Superbowl JB 9, Angsana Ipoh Mall',
                'programme' => [],
            ]);

            $i = 0;
            foreach (self::SQUADS as $name => [$lane]) {
                $tournament->teams()->create(['name' => $name, 'lane' => $lane, 'sort_order' => ++$i]);
            }

            return $tournament;
        });
    }

    /** @return array{0: int, 1: int, 2: list<string>} members, guests, captains left as guests */
    private function placeSquads(?Tournament $tournament, bool $dryRun): array
    {
        $users = User::query()->whereNull('left_at')->whereNull('anonymised_at')->orderBy('name')->get();
        $tournament?->load('players');

        $rows = collect();
        foreach (self::SQUADS as $team => [, $players]) {
            foreach ($players as [$name, $gender]) {
                $rows->push([
                    'team' => $team,
                    'name' => $name,
                    'division' => $gender === 'L' ? Division::Men : Division::Women,
                    'captain' => self::CAPTAINS[$team] === $name,
                    'candidates' => $this->candidates($name, $users),
                ]);
            }
        }

        // Someone who is the only match for two names on the sheet (the two
        // Aisyahs, say) can't safely be either of them.
        $claims = $rows->filter(fn (array $row) => $row['candidates']->count() === 1)
            ->countBy(fn (array $row) => $row['candidates']->first()->id);

        $members = 0;
        $guests = 0;
        $guestCaptains = [];

        foreach ($rows->groupBy('team') as $teamName => $teamRows) {
            $this->newLine();
            $this->line("  <options=bold>{$teamName}</>");

            /** @var TournamentTeam|null $team */
            $team = $tournament?->teams()->where('name', $teamName)->first();

            if ($tournament && ! $team) {
                $this->components->twoColumnDetail('  Team', '<fg=yellow>no longer exists — skipped</>');

                continue;
            }

            foreach ($teamRows as $row) {
                $label = "  {$row['division']->label()} · {$row['name']}".($row['captain'] ? ' ♛' : '');
                $candidates = $row['candidates'];

                $why = match (true) {
                    $candidates->isEmpty() => 'no roster match',
                    $candidates->count() > 1 => 'matches '.$candidates->pluck('name')->implode(', '),
                    $claims[$candidates->first()->id] > 1 => $candidates->first()->name.' also matches another name',
                    default => null,
                };

                $user = $why ? null : $candidates->first();

                $already = $tournament?->players->first(fn (TournamentPlayer $p) => $user
                    ? $p->user_id === $user->id
                    : $p->tournament_team_id === $team->id && $p->user_id === null && $p->guest_name === $row['name']);

                if ($already) {
                    $note = 'already in a squad';

                    if ($already->tournament_team_id !== $team->id) {
                        $elsewhere = $tournament->teams()->whereKey($already->tournament_team_id)->value('name');
                        $note = "<fg=yellow>in {$elsewhere} on the site, {$teamName} on the sheet — left as is</>";
                    } elseif ($row['captain'] && ! $already->is_captain && ! $already->isGuest()
                        && ! $team->players()->where('is_captain', true)->exists()) {
                        $dryRun || $already->update(['is_captain' => true]);
                        $note = '<fg=green>already in the squad, '.($dryRun ? 'would be made' : 'made').' captain</>';
                    }

                    $this->components->twoColumnDetail($label, str_starts_with($note, '<') ? $note : "<fg=gray>{$note}</>");

                    continue;
                }

                if (! $dryRun) {
                    $player = TournamentPlayer::create([
                        'tournament_id' => $tournament->id,
                        'tournament_team_id' => $team->id,
                        'user_id' => $user?->id,
                        'guest_name' => $user ? null : $row['name'],
                        'division' => $row['division'],
                        // Guests can't sign in, so they can't be captain; and
                        // a captain an admin has already set is never displaced.
                        'is_captain' => $user && $row['captain']
                            && ! $team->players()->where('is_captain', true)->exists(),
                    ]);
                    $tournament->players->push($player);
                }

                if ($user) {
                    $members++;
                    $this->components->twoColumnDetail($label, '<fg=green>'.$user->name.'</>');
                } else {
                    $guests++;
                    $this->components->twoColumnDetail($label, "<fg=yellow>guest — {$why}</>");

                    if ($row['captain']) {
                        $guestCaptains[] = "{$row['name']} ({$teamName})";
                    }
                }
            }
        }

        return [$members, $guests, $guestCaptains];
    }

    /**
     * Roster members whose name contains every word of the sheet's name. A
     * member whose whole name is exactly the sheet's wins outright: "Mior" is
     * the roster's "Mior", not "Mior Hariz".
     */
    private function candidates(string $name, Collection $users): Collection
    {
        $wanted = $this->words($name);
        $matches = $users->filter(fn (User $user) => array_diff($wanted, $this->words($user->name)) === [])->values();
        $exact = $matches->filter(fn (User $user) => $this->words($user->name) === $wanted)->values();

        return $exact->isNotEmpty() ? $exact : $matches;
    }

    /** @return list<string> */
    private function words(string $value): array
    {
        return preg_split('/[^A-Z0-9]+/', Str::upper(Str::ascii($value)), -1, PREG_SPLIT_NO_EMPTY);
    }
}
