@use('App\Enums\Division')
@use('App\Livewire\Tournaments\Bowling')
@use('App\Services\BowlingRecorder')

@php
    $words = preg_split('/\s+/', trim($tournament->name));
    $lastWord = array_pop($words);

    $pill = 'cursor-pointer rounded-sm border px-4 py-2 font-cond text-[13px] font-semibold tracking-wide-cond uppercase transition';
    $subPill = 'cursor-pointer rounded-sm border px-4 py-1.5 font-cond text-xs font-semibold tracking-wide-cond uppercase transition';
    $smallBtn = 'cursor-pointer rounded-sm border px-3 py-1.5 font-cond text-xs font-semibold tracking-wide-cond uppercase transition disabled:cursor-not-allowed disabled:opacity-40';
    $scoreInput = 'w-16 border border-gold/50 bg-ink px-1 py-2 text-center font-display text-xl text-bone outline-none focus:border-gold-bright';
    $badge = 'flex-none rounded-sm border px-2 py-1 font-cond text-[10px] font-semibold tracking-wide-cond uppercase';
    $error = 'w-full font-cond text-sm text-blood-bright';
    $empty = 'border border-ink-3 bg-ink-2 px-6 py-8 text-center font-cond text-sm tracking-wide text-bone-dim uppercase';
    $gameLabel = fn ($game) => $game === 'total' ? 'Final total' : 'Game '.$game;
@endphp

<div @if ($polls) wire:poll.15s @endif>
    @include('livewire.tournaments.partials.guest-bar')

    <div class="mx-auto max-w-4xl px-5 py-12 pb-20">
        <x-ui.eyebrow class="text-center">Tournament</x-ui.eyebrow>
        <h1 class="mt-3 text-center font-display text-4xl leading-[0.95] font-bold uppercase sm:text-6xl">
            {{ implode(' ', $words) }} <span class="text-blood">{{ $lastWord }}</span>
        </h1>
        <p class="mt-3 text-center font-cond text-sm tracking-wide text-bone-dim uppercase">
            @if ($tournament->starts_at)
                <b class="font-semibold text-bone">{{ $tournament->starts_at->format('j M') }}</b>
                · {{ $tournament->starts_at->format('D g:ia') }}
            @endif
            @if ($tournament->location) · {{ $tournament->location }} @endif
        </p>

        @if ($isAdmin)
            <div class="mt-5 flex flex-wrap justify-center gap-2">
                <a href="{{ route('tournaments.setup', $tournament) }}"
                   class="{{ $smallBtn }} border-gold text-gold hover:bg-gold hover:text-ink">Set up teams &amp; lanes</a>
            </div>
        @endif

        <div class="mt-8 flex flex-wrap justify-center gap-1.5" role="tablist">
            @foreach (Bowling::TABS as $key => $label)
                <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        wire:click="showTab('{{ $key }}')"
                        @class([
                            $pill,
                            'border-gold bg-gold text-ink' => $tab === $key,
                            'border-ink-3 text-bone-dim hover:text-bone' => $tab !== $key,
                        ])>{{ $label }}</button>
            @endforeach
        </div>

        @if ($flash)
            <div class="mt-6 border border-gold bg-gold/10 px-4 py-3 font-cond text-sm tracking-wide text-bone" role="status">
                {{ $flash }}
            </div>
        @endif

        {{-- ============================================================ programme --}}
        @if ($tab === 'programme')
            <x-ui.section-head>Programme</x-ui.section-head>

            @if (empty($programme))
                <p class="{{ $empty }}">The programme hasn't been posted yet.</p>
            @else
                <div class="overflow-x-auto border border-ink-3 bg-ink-2">
                    <table class="w-full font-cond text-[15px]">
                        <tbody class="divide-y divide-ink-3">
                            @foreach ($programme as $row)
                                <tr @class(['bg-bone/[0.02]' => $row['kind'] === 'break'])>
                                    <td class="w-px px-4 py-3 align-top font-semibold whitespace-nowrap text-gold-bright">{{ $row['time'] }}</td>
                                    <td class="px-4 py-3">
                                        <span class="font-medium tracking-wide text-bone">{{ $row['activity'] }}</span>
                                        @if ($row['detail'] !== '')
                                            <span class="mt-0.5 block text-[13px] text-bone-dim">{{ $row['detail'] }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($board->teams->contains(fn ($t) => $t->lane))
                <div class="mt-6 grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach ($board->teams as $laneTeam)
                        <div class="border border-ink-3 bg-ink-2 px-3 py-2.5 font-cond" wire:key="lane-{{ $laneTeam->id }}">
                            <span class="block text-[11px] font-semibold tracking-label text-gold uppercase">{{ $laneTeam->name }}</span>
                            <span class="text-[15px] text-bone">Lane {{ $laneTeam->lane ?? '–' }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        @endif

        {{-- =============================================================== roster --}}
        @if ($tab === 'roster')
            <x-ui.section-head>Roster</x-ui.section-head>

            @if ($isAdmin)
                <p class="-mt-1 mb-4 font-cond text-sm tracking-wide text-bone-dim">
                    Tap <b class="text-gold">C</b> to set a team's captain — the one person who keys in its scores.
                    Guests can't be captain: they have no staff account to sign in with.
                </p>
            @endif

            <div class="grid gap-3.5 sm:grid-cols-2">
                @forelse ($board->teams as $rosterTeam)
                    <div class="border border-ink-3 bg-ink-2" wire:key="roster-{{ $rosterTeam->id }}">
                        <h3 class="flex items-baseline justify-between bg-gold px-4 py-3 font-display text-base font-bold tracking-wider text-ink uppercase">
                            {{ $rosterTeam->name }}
                            @if ($rosterTeam->lane)
                                <span class="font-cond text-xs tracking-wide-cond">Lane {{ $rosterTeam->lane }}</span>
                            @endif
                        </h3>

                        <div class="px-4 py-2">
                            @forelse ($rosterTeam->players as $player)
                                <div class="flex items-center justify-between gap-2 border-b border-ink-3 py-1.5 last:border-b-0"
                                     wire:key="roster-player-{{ $player->id }}">
                                    <span @class([
                                        'min-w-0 truncate font-cond text-[15px] tracking-wide uppercase',
                                        'text-bone' => ! $player->is_out,
                                        'text-bone-dim line-through' => $player->is_out,
                                    ])>{{ $player->displayName() }}</span>

                                    <span class="flex flex-none items-center gap-1.5">
                                        <span class="{{ $badge }} border-ink-3 text-bone-dim">{{ $player->division === Division::Men ? 'L' : 'P' }}</span>
                                        @if ($player->isGuest())
                                            <span class="{{ $badge }} border-ink-3 text-bone-dim">Guest</span>
                                        @endif

                                        @if ($isAdmin)
                                            <button type="button" wire:click="toggleCaptain({{ $player->id }})"
                                                    aria-pressed="{{ $player->is_captain ? 'true' : 'false' }}"
                                                    aria-label="Captain: {{ $player->displayName() }}"
                                                    @disabled($player->isGuest())
                                                    @class([
                                                        $smallBtn, 'px-2.5 py-1',
                                                        'border-gold bg-gold/15 text-gold-bright' => $player->is_captain,
                                                        'border-ink-3 text-bone-dim hover:text-bone' => ! $player->is_captain,
                                                    ])>C</button>
                                            <button type="button" wire:click="toggleOut({{ $player->id }})"
                                                    aria-pressed="{{ $player->is_out ? 'true' : 'false' }}"
                                                    aria-label="Not attending: {{ $player->displayName() }}"
                                                    @class([
                                                        $smallBtn, 'px-2.5 py-1',
                                                        'border-blood bg-blood/15 text-blood-bright' => $player->is_out,
                                                        'border-ink-3 text-bone-dim hover:text-bone' => ! $player->is_out,
                                                    ])>Out</button>
                                        @else
                                            @if ($player->is_captain)
                                                <span class="{{ $badge }} border-gold/60 bg-gold/10 text-gold-bright" title="Captain">C</span>
                                            @endif
                                            @if ($player->is_out)
                                                <span class="{{ $badge }} border-blood bg-blood/10 text-blood-bright">Out</span>
                                            @endif
                                        @endif
                                    </span>
                                </div>
                            @empty
                                <p class="py-1.5 font-cond text-sm text-bone-dim">No one yet.</p>
                            @endforelse
                        </div>
                    </div>
                @empty
                    <p class="{{ $empty }} sm:col-span-2">Teams haven't been drawn yet.</p>
                @endforelse
            </div>
        @endif

        {{-- ============================================================== matches --}}
        @if ($tab === 'matches')
            @if (! $team)
                <x-ui.section-head>Pick your team</x-ui.section-head>

                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                    @forelse ($board->teams as $pick)
                        @php
                            $line = $board->teamLine($pick);
                            $pct = $line['bowlers'] ? round($line['done'] / $line['bowlers'] * 100) : 0;
                            $captain = $board->captain($pick);
                        @endphp
                        <button type="button" wire:click="openTeamPage({{ $pick->id }})" wire:key="pick-{{ $pick->id }}"
                                @class([
                                    'flex cursor-pointer flex-col items-center gap-1.5 border bg-ink-2 px-3 py-4 text-center transition hover:border-gold',
                                    'border-gold' => $pct >= 100,
                                    'border-ink-3' => $pct < 100,
                                ])>
                            <span class="font-display text-lg font-bold tracking-wide text-bone uppercase">{{ $pick->name }}</span>
                            @if ($pick->lane)
                                <span class="font-cond text-[11px] tracking-label text-bone-dim uppercase">Lane {{ $pick->lane }}</span>
                            @endif
                            <span class="font-cond text-xs tracking-wide text-gold">
                                {{ $captain ? '♛ '.$captain->displayName() : 'No captain yet' }}
                            </span>
                            <span class="font-cond text-xs tracking-wide text-bone-dim uppercase">{{ $line['done'] }}/{{ $line['bowlers'] }} done</span>
                            <span class="block h-1 w-full overflow-hidden bg-ink-3">
                                <span class="block h-full bg-gold" style="width: {{ $pct }}%"></span>
                            </span>
                        </button>
                    @empty
                        <p class="{{ $empty }} col-span-2 sm:col-span-4">Teams haven't been drawn yet.</p>
                    @endforelse
                </div>
            @else
                @php $line = $board->teamLine($team); $captain = $board->captain($team); @endphp

                <button type="button" wire:click="openTeamPage(null)"
                        class="mt-8 cursor-pointer font-cond text-sm font-semibold tracking-wide-cond text-gold uppercase hover:text-gold-bright">
                    ‹ Change team
                </button>

                <div class="mt-3 grid grid-cols-3 border border-gold/60 bg-ink-2 text-center">
                    <div class="col-span-3 border-b border-ink-3 px-4 py-3">
                        <span class="block font-display text-2xl font-bold tracking-wide uppercase">{{ $team->name }}</span>
                        <span class="font-cond text-xs tracking-wide text-bone-dim uppercase">
                            @if ($team->lane) Lane {{ $team->lane }} · @endif
                            Captain {{ $captain?->displayName() ?? 'not set' }}
                        </span>
                    </div>
                    @foreach (['Game 1' => $line['g1'], 'Game 2' => $line['g2'], 'Total' => $line['total']] as $label => $value)
                        <div @class(['px-2 py-3', 'border-r border-ink-3' => ! $loop->last])>
                            <span class="block font-cond text-[11px] tracking-label text-gold uppercase">{{ $label }}</span>
                            <span @class(['font-display text-3xl font-bold', 'text-gold-bright' => $loop->last])>{{ $value }}</span>
                        </div>
                    @endforeach
                </div>

                @if ($canScore)
                    <p class="mt-4 font-cond text-sm tracking-wide text-bone-dim">
                        Each score saves as you leave its box. Leave a box empty to clear it.
                    </p>
                @elseif (auth()->guest())
                    <p class="mt-4 border border-ink-3 bg-ink-2 px-4 py-3 font-cond text-sm tracking-wide text-bone-dim">
                        Captain of {{ $team->name }}?
                        <a href="{{ route('login') }}" class="font-semibold text-gold hover:text-gold-bright">Sign in with your staff account</a>
                        to key in your team's scores.
                    </p>
                @else
                    <p class="mt-4 border border-ink-3 bg-ink-2 px-4 py-3 font-cond text-sm tracking-wide text-bone-dim">
                        Only {{ $team->name }}'s captain can key in these scores.
                    </p>
                @endif

                <div class="mt-4 border border-ink-3 bg-ink-2">
                    <div class="grid grid-cols-[1fr_4.5rem_4.5rem_3.5rem] items-center gap-2 border-b border-ink-3 px-3 py-2.5 font-cond text-[11px] font-semibold tracking-label text-gold uppercase">
                        <span>Bowler</span><span class="text-center">G1</span><span class="text-center">G2</span><span class="text-center">Total</span>
                    </div>

                    @forelse ($team->players as $player)
                        <div wire:key="row-{{ $player->id }}"
                             @class([
                                 'grid grid-cols-[1fr_4.5rem_4.5rem_3.5rem] items-center gap-2 border-b border-ink-3 px-3 py-2 last:border-b-0',
                                 'opacity-40' => $player->is_out,
                             ])>
                            <span class="flex min-w-0 items-center gap-1.5">
                                <span class="truncate font-cond text-[15px] tracking-wide text-bone uppercase">{{ $player->displayName() }}</span>
                                @if ($player->is_captain) <span class="text-gold" title="Captain">♛</span> @endif
                                <span class="{{ $badge }} border-ink-3 text-bone-dim">{{ $player->division === Division::Men ? 'L' : 'P' }}</span>
                            </span>

                            @foreach (BowlingRecorder::GAMES as $game)
                                @if ($canScore)
                                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="3" placeholder="–"
                                           wire:model.blur="scores.{{ $player->id }}.{{ $game }}"
                                           aria-label="{{ $player->displayName() }} game {{ $game }}"
                                           @class([$scoreInput, 'mx-auto !w-full', '!border-blood' => $errors->has("scores.{$player->id}.{$game}")])>
                                @else
                                    <span class="text-center font-display text-xl">{{ $board->score($player, $game) ?? '–' }}</span>
                                @endif
                            @endforeach

                            <span class="text-center font-display text-xl font-bold text-gold-bright">
                                {{ $board->hasAny($player) ? $board->total($player) : '' }}
                            </span>

                            @foreach (BowlingRecorder::GAMES as $game)
                                @error("scores.{$player->id}.{$game}") <p class="{{ $error }} col-span-4">{{ $player->displayName() }}, game {{ $game }}: {{ $message }}</p> @enderror
                            @endforeach
                        </div>
                    @empty
                        <p class="px-4 py-6 text-center font-cond text-sm text-bone-dim">No bowlers in this team yet.</p>
                    @endforelse
                </div>

                {{-- ------------------------------------------------------ proof --}}
                @if ($canScore)
                    <x-ui.section-head>Proof photo</x-ui.section-head>
                    <p class="-mt-1 mb-3 font-cond text-sm tracking-wide text-bone-dim">
                        Snap the lane screen after each game. Only admins and {{ $team->name }}'s captain can see these.
                    </p>

                    <div class="grid gap-2.5 sm:grid-cols-2">
                        @foreach (BowlingRecorder::GAMES as $game)
                            <label class="flex cursor-pointer items-center gap-3 border border-dashed border-gold/60 bg-gold/5 px-4 py-3.5 transition hover:bg-gold/10">
                                <span class="font-display text-base font-bold tracking-wide text-gold uppercase">📷 Game {{ $game }}</span>
                                <span class="font-cond text-xs tracking-wide text-bone-dim" wire:loading wire:target="proof{{ $game }}">Uploading…</span>
                                <input type="file" accept="image/*" capture="environment" class="sr-only" wire:model="proof{{ $game }}">
                            </label>
                            @error("proof{$game}") <p class="{{ $error }}">{{ $message }}</p> @enderror
                        @endforeach
                    </div>

                    @if ($proofs->isNotEmpty())
                        <ul class="mt-3 divide-y divide-ink-3 border border-ink-3 bg-ink-2 font-cond text-sm">
                            @foreach ($proofs as $proof)
                                <li class="flex items-center justify-between gap-3 px-4 py-2.5" wire:key="proof-{{ $proof->id }}">
                                    <span class="text-bone">Game {{ $proof->game }}
                                        <span class="text-bone-dim">· {{ $proof->created_at->format('g:ia') }} · {{ $proof->uploadedBy?->displayName() }}</span>
                                    </span>
                                    <a href="{{ route('tournaments.proof', $proof) }}" target="_blank" rel="noopener"
                                       class="font-semibold tracking-wide-cond text-gold uppercase hover:text-gold-bright">View</a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            @endif
        @endif

        {{-- ============================================================ standings --}}
        @if ($tab === 'standings')
            @php $live = $board->live(); @endphp

            <x-ui.section-head>Standings</x-ui.section-head>

            {{-- Live leader --}}
            <div class="border border-gold/60 bg-ink-2 px-4 py-4">
                <div class="flex items-center justify-between gap-3">
                    <span class="flex items-center gap-2 font-cond text-xs font-semibold tracking-label text-blood-bright uppercase">
                        <span class="h-2 w-2 animate-pulse rounded-full bg-blood-bright"></span> Live
                    </span>
                    <span class="rounded-full bg-gold px-3 py-1 font-cond text-[11px] font-semibold tracking-label text-ink uppercase">
                        {{ $gameLabel($live['game']) }}
                    </span>
                </div>
                <div class="mt-3 flex items-end justify-between gap-3">
                    <div>
                        <span class="block font-cond text-[11px] tracking-label text-bone-dim uppercase">Leading</span>
                        <span class="font-display text-3xl font-bold tracking-wide text-gold-bright uppercase">{{ $live['team']?->name ?? 'No scores yet' }}</span>
                    </div>
                    <div class="text-right">
                        <span class="block font-cond text-[11px] tracking-label text-bone-dim uppercase">Pins</span>
                        <span class="font-display text-5xl font-bold">{{ $live['points'] }}</span>
                    </div>
                </div>
                @php $pct = $live['bowlers'] ? round($live['entered'] / $live['bowlers'] * 100) : 0; @endphp
                <span class="mt-4 block h-1.5 overflow-hidden bg-ink-3"><span class="block h-full bg-gold" style="width: {{ $pct }}%"></span></span>
                <span class="mt-1.5 flex justify-between font-cond text-[11px] tracking-label text-bone-dim uppercase">
                    <span>{{ $live['entered'] }}/{{ $live['bowlers'] }} bowlers in</span><span>{{ $pct }}%</span>
                </span>
            </div>

            {{-- Teams --}}
            <div class="mt-8 mb-3 flex flex-wrap items-center justify-between gap-2">
                <span class="font-display text-sm font-semibold tracking-label text-gold-bright uppercase">Teams</span>
                <span class="flex gap-2">
                    @foreach (['total' => 'Total pins', 'average' => 'Average / game'] as $key => $label)
                        <button type="button" wire:click="rankTeamsBy('{{ $key }}')" aria-pressed="{{ $rankBy === $key ? 'true' : 'false' }}"
                                @class([
                                    $subPill,
                                    'border-blood bg-blood text-bone' => $rankBy === $key,
                                    'border-ink-3 bg-ink-2 text-bone-dim hover:text-bone' => $rankBy !== $key,
                                ])>{{ $label }}</button>
                    @endforeach
                </span>
            </div>

            <div class="overflow-x-auto border border-ink-3 bg-ink-2">
                <table class="w-full min-w-[420px] font-cond text-[15px]">
                    <thead>
                        <tr class="border-b border-ink-3 text-center text-[11px] tracking-wide-cond text-gold uppercase">
                            <th class="px-2 py-3 font-semibold">#</th>
                            <th class="px-2 py-3 text-left font-semibold">Team</th>
                            <th class="px-2 py-3 font-semibold">Bowled</th>
                            <th class="px-2 py-3 font-semibold">G1</th>
                            <th class="px-2 py-3 font-semibold">G2</th>
                            <th class="px-2 py-3 font-semibold">{{ $rankBy === 'average' ? 'Avg' : 'Total' }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-3 text-center">
                        @foreach ($board->teamRanking($rankBy) as $row)
                            <tr wire:key="rank-{{ $row['team']->id }}">
                                <td @class(['px-2 py-3 font-semibold', 'text-gold-bright' => $row['rank'] === 1, 'text-bone-dim' => $row['rank'] !== 1])>{{ $row['rank'] }}</td>
                                <td class="px-2 py-3 text-left font-semibold tracking-wide uppercase">{{ $row['team']->name }}</td>
                                <td class="px-2 py-3 text-bone-dim">{{ $row['done'] }}/{{ $row['bowlers'] }}</td>
                                <td class="px-2 py-3">{{ $row['g1'] }}</td>
                                <td class="px-2 py-3">{{ $row['g2'] }}</td>
                                <td class="px-2 py-3 font-display font-bold text-gold-bright">
                                    {{ $rankBy === 'average' ? number_format($row['average'], 1) : $row['total'] }}
                                </td>
                            </tr>
                        @endforeach
                        @foreach ($board->teamsNotStarted() as $waiting)
                            <tr class="text-bone-dim" wire:key="waiting-{{ $waiting->id }}">
                                <td class="px-2 py-3">–</td>
                                <td class="px-2 py-3 text-left tracking-wide uppercase">{{ $waiting->name }}</td>
                                <td class="px-2 py-3" colspan="4">Not started</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($rankBy === 'total' && $board->teams->map(fn ($t) => $board->teamLine($t)['bowlers'])->unique()->count() > 1)
                <p class="mt-2 font-cond text-xs tracking-wide text-bone-dim">
                    Teams have different numbers of bowlers. Average per game compares them fairly.
                </p>
            @endif

            {{-- Individuals --}}
            <div class="mt-8 grid gap-4 sm:grid-cols-2">
                @foreach ([[Division::Men, 'Top 10 · Men'], [Division::Women, 'Top 10 · Women']] as [$division, $title])
                    <div class="border border-ink-3 bg-ink-2">
                        <h3 class="border-b border-ink-3 px-4 py-3 font-display text-sm font-semibold tracking-label text-gold-bright uppercase">{{ $title }}</h3>
                        @forelse ($board->individuals($division) as $row)
                            <div class="flex items-center gap-3 border-b border-ink-3 px-4 py-2 last:border-b-0" wire:key="ind-{{ $row['player']->id }}">
                                <span @class(['w-6 text-center font-display text-lg font-bold', 'text-gold-bright' => $row['rank'] <= 3, 'text-bone-dim' => $row['rank'] > 3])>{{ $row['rank'] }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-cond text-[15px] tracking-wide text-bone uppercase">{{ $row['player']->displayName() }}</span>
                                    <span class="font-cond text-[11px] tracking-wide text-bone-dim uppercase">
                                        {{ $board->team($row['player']->tournament_team_id)?->name }}
                                        · {{ $board->score($row['player'], 1) ?? '–' }} + {{ $board->score($row['player'], 2) ?? '–' }}
                                    </span>
                                </span>
                                <span class="font-display text-2xl font-bold text-gold-bright">{{ $row['total'] }}</span>
                            </div>
                        @empty
                            <p class="px-4 py-6 text-center font-cond text-sm text-bone-dim">No scores yet.</p>
                        @endforelse
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
