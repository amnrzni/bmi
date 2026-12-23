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

    // From the organisers' mockup (KUDETAH Skor Bowling v32).
    $letter = fn ($team) => Str::upper(Str::limit(Str::afterLast(trim($team->name), ' '), 2, ''));
    $crown = '<svg viewBox="0 0 24 17" aria-hidden="true" class="inline-block h-[0.85em] w-auto fill-current text-gold drop-shadow-[0_0_5px_rgba(201,165,78,0.55)]"><path d="M2.2 15.5 1 5.2l5.3 4.4L12 3l5.7 6.6L23 5.2l-1.2 10.3z"/><circle cx="1.3" cy="4.4" r="1.5"/><circle cx="12" cy="2.2" r="1.7"/><circle cx="22.7" cy="4.4" r="1.5"/></svg>';
    $badgeRing = 'inline-flex flex-none items-center justify-center rounded-full border-gold bg-[radial-gradient(circle_at_35%_30%,#3a0a0e,#0a0a0d)] font-display font-bold text-gold shadow-[0_0_20px_rgba(201,165,78,0.3)]';
    $division = fn ($player) => $player->division === Division::Men
        ? ['L', 'bg-[#2b2418] text-[#d8b865]']
        : ['P', 'bg-[#33182a] text-[#ff9ccb]'];
    $chip = 'flex-none rounded-[3px] px-1.5 py-0.5 font-cond text-[11px] font-bold';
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
            <div class="mt-5 flex flex-wrap items-center justify-center gap-2">
                <a href="{{ route('tournaments.setup', $tournament) }}"
                   class="{{ $smallBtn }} border-gold text-gold hover:bg-gold hover:text-ink">Set up teams &amp; lanes</a>
                <span class="ml-2 font-cond text-xs font-semibold tracking-wide-cond text-bone-dim uppercase">Captains can key in:</span>
                @foreach (BowlingRecorder::GAMES as $game)
                    @php $open = $tournament->bowlingGameOpen($game); @endphp
                    <button type="button" wire:click="toggleGame({{ $game }})" aria-pressed="{{ $open ? 'true' : 'false' }}"
                            wire:confirm="{{ $open ? "Lock game {$game}? Captains won't be able to change its scores." : "Open game {$game} for captains?" }}"
                            @class([
                                $smallBtn,
                                'border-[#3fbf7f] bg-[#3fbf7f]/15 text-[#3fbf7f]' => $open,
                                'border-blood bg-blood/15 text-blood-bright' => ! $open,
                            ])>Game {{ $game }} · {{ $open ? 'Open' : 'Locked' }}</button>
                @endforeach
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
                                        @php [$dLabel, $dClass] = $division($player); @endphp
                                        <span class="{{ $chip }} {{ $dClass }}">{{ $dLabel }}</span>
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
                                    'flex cursor-pointer flex-col items-center gap-1 rounded-[4px] border bg-[#111014] px-3 pt-5 pb-4 text-center transition hover:border-gold',
                                    'border-[#3fbf7f]/60' => $pct >= 100,
                                    'border-[#1d1c21]' => $pct < 100,
                                ])>
                            <span class="{{ $badgeRing }} mb-2 h-16 w-16 border-[3px] text-4xl">{{ $letter($pick) }}</span>
                            <span class="font-display text-xl font-bold tracking-wide text-bone uppercase">{{ $pick->name }}</span>
                            @if ($pick->lane)
                                <span class="font-cond text-[11px] font-bold tracking-[0.1em] text-bone-dim uppercase">Lane {{ $pick->lane }}</span>
                            @endif
                            <span class="font-cond text-xs font-bold tracking-[0.1em] text-gold">
                                @if ($captain) {!! $crown !!} {{ $captain->displayName() }} @else No captain yet @endif
                            </span>
                            <span @class([
                                'mt-1.5 font-cond text-xs font-bold tracking-[0.1em] uppercase',
                                'text-[#3fbf7f]' => $pct >= 100,
                                'text-bone' => $pct < 100,
                            ])>{{ $pct >= 100 ? '✓ Done' : $line['done'].'/'.$line['bowlers'].' done' }}</span>
                            <span class="mt-1 block h-1.5 w-full overflow-hidden rounded-full bg-black">
                                <span class="block h-full rounded-full bg-gradient-to-r from-[#b8132a] to-gold" style="width: {{ $pct }}%"></span>
                            </span>
                        </button>
                    @empty
                        <p class="{{ $empty }} col-span-2 sm:col-span-4">Teams haven't been drawn yet.</p>
                    @endforelse
                </div>
            @else
                @php $line = $board->teamLine($team); $captain = $board->captain($team); @endphp

                @php $done = $line['done']; @endphp
                <button type="button" wire:click="openTeamPage(null)"
                        class="mt-8 cursor-pointer font-cond text-sm font-bold tracking-wide-cond text-gold uppercase hover:text-gold-bright">
                    ‹ Change team
                </button>

                {{-- Scoreboard, as on the mockup --}}
                <div class="relative mt-3 mb-6 rounded-[4px] border border-[#1d1c21] bg-black px-2 pt-9 pb-8 sm:px-4">
                    @if ($tournament->starts_at)
                        <span class="absolute top-[-1px] left-1/2 -translate-x-1/2 rounded-b-xl bg-gradient-to-r from-[#9c0a14] to-[#b8132a] px-4 py-1.5 font-cond text-[11px] font-bold tracking-[0.14em] whitespace-nowrap text-white uppercase">
                            {{ $tournament->starts_at->format('l, j F Y') }}
                        </span>
                    @endif

                    <div class="grid grid-cols-[auto_1fr_auto] items-center gap-1 sm:grid-cols-[1fr_auto_1fr] sm:gap-2">
                        <div class="flex min-w-0 flex-col items-center gap-0.5">
                            <span class="{{ $badgeRing }} h-12 w-12 border-2 text-2xl sm:h-16 sm:w-16 sm:border-[3px] sm:text-4xl">{{ $letter($team) }}</span>
                            <b class="mt-1 font-display text-sm font-bold tracking-wide uppercase sm:text-lg">{{ $team->name }}</b>
                            @if ($team->lane)
                                <small class="font-cond text-[9px] font-bold tracking-[0.1em] text-bone-dim uppercase sm:text-[11px]">Lane {{ $team->lane }}</small>
                            @endif
                        </div>

                        <div class="px-1">
                            <div class="relative bg-[#262626] px-2 pt-2.5 pb-3 text-center [clip-path:polygon(11%_0,89%_0,100%_50%,89%_100%,11%_100%,0_50%)] sm:min-w-[190px] sm:px-5">
                                <div class="absolute inset-[2px] bg-black [clip-path:polygon(11%_0,89%_0,100%_50%,89%_100%,11%_100%,0_50%)]"></div>
                                <small class="relative block font-cond text-[8px] font-bold tracking-[0.12em] text-bone-dim uppercase sm:text-[9px] sm:tracking-[0.2em]">Game 1 : Game 2</small>
                                <div class="relative flex items-center justify-center gap-1.5 sm:gap-2.5">
                                    <b class="font-display text-2xl leading-none font-bold text-white tabular-nums sm:text-5xl">{{ $line['g1'] }}</b>
                                    <span class="font-display text-xl font-bold text-gold sm:text-3xl">:</span>
                                    <b class="font-display text-2xl leading-none font-bold text-white tabular-nums sm:text-5xl">{{ $line['g2'] }}</b>
                                </div>
                            </div>
                        </div>

                        <div class="flex min-w-0 flex-col items-center gap-0.5">
                            <small class="text-center font-cond text-[8px] font-bold tracking-[0.1em] text-bone-dim uppercase sm:text-[11px]">Total pins</small>
                            <b class="font-display text-3xl leading-none font-bold text-gold [text-shadow:0_0_22px_rgba(201,165,78,0.45)] sm:text-6xl">{{ $line['total'] }}</b>
                            <small class="hidden font-cond text-[11px] font-bold tracking-[0.1em] text-bone-dim uppercase sm:block">{{ $done }}/{{ $line['bowlers'] }} done</small>
                        </div>
                    </div>

                    <span class="absolute bottom-[-13px] left-1/2 -translate-x-1/2 rounded-[10px] border-[3px] border-ink bg-[#f2b705] px-4 py-1 font-cond text-xs font-bold tracking-[0.16em] text-ink uppercase">Live</span>
                </div>

                {{-- Who may key in --}}
                <div @class([
                    'flex items-center gap-3 rounded-[3px] border px-3.5 py-3',
                    'border-[#3fbf7f]/40 bg-[#3fbf7f]/[0.06]' => $canScore,
                    'border-[#b8132a]/50 bg-[#b8132a]/[0.08]' => ! $canScore,
                ])>
                    <span class="flex-none text-xl">{!! $crown !!}</span>
                    <span class="min-w-0 flex-1">
                        <b class="block font-cond text-xs font-bold tracking-[0.18em] text-bone uppercase">
                            {{ $canScore ? 'Key in open' : 'Captain only' }}
                        </b>
                        <small class="font-cond text-xs font-semibold tracking-[0.06em] text-bone-dim">
                            @if ($canScore)
                                Each score saves as you leave its box. Leave a box empty to clear it.
                                @if (! $isAdmin)
                                    @foreach (BowlingRecorder::GAMES as $game)
                                        @unless ($tournament->bowlingGameOpen($game))
                                            <span class="mt-1 block text-[#ffe08a]">🔒 Game {{ $game }} is locked until the organisers open it.</span>
                                        @endunless
                                    @endforeach
                                @endif
                            @else
                                {{ $captain?->displayName() ?? 'No captain yet' }} · captain {{ $team->name }}
                            @endif
                        </small>
                    </span>
                    @if ($canScore && ! $isAdmin && collect(BowlingRecorder::GAMES)->contains(fn ($g) => ! $tournament->bowlingGameOpen($g)))
                        <button type="button" wire:click="$refresh"
                                class="flex-none cursor-pointer rounded-[3px] border border-gold px-3.5 py-2 font-cond text-[11px] font-bold tracking-[0.14em] text-gold uppercase hover:bg-gold hover:text-ink">Refresh</button>
                    @endif
                    @guest
                        <a href="{{ route('login') }}"
                           class="flex-none rounded-[3px] border border-gold bg-gold px-3.5 py-2 font-cond text-[11px] font-bold tracking-[0.14em] text-ink uppercase hover:bg-gold-bright">Sign in</a>
                    @endguest
                </div>

                {{-- Snap skor: a photo of the lane screen as proof --}}
                @if ($canScore)
                    <div class="mt-2.5 flex flex-wrap items-center gap-3 rounded-[3px] border border-dashed border-gold/60 bg-gold/[0.05] px-4 py-3">
                        <svg viewBox="0 0 24 24" aria-hidden="true" class="h-6 w-6 flex-none fill-none stroke-gold stroke-2"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg>
                        <span class="min-w-0 flex-1 basis-48">
                            <b class="block font-display text-lg font-bold tracking-wide text-gold uppercase">Snap skor</b>
                            <small class="font-cond text-[13px] text-bone-dim">Photo of the lane screen after each game, as proof.</small>
                        </span>
                        <span class="flex w-full gap-2 sm:w-auto">
                            @foreach (BowlingRecorder::GAMES as $game)
                                <label class="flex-1 cursor-pointer rounded-[3px] text-center sm:flex-none border border-gold px-3 py-2 font-cond text-xs font-bold tracking-[0.1em] text-gold uppercase transition hover:bg-gold hover:text-ink">
                                    <span wire:loading.remove wire:target="proof{{ $game }}">Game {{ $game }}</span>
                                    <span wire:loading wire:target="proof{{ $game }}">Uploading…</span>
                                    <input type="file" accept="image/*" capture="environment" class="sr-only" wire:model="proof{{ $game }}">
                                </label>
                            @endforeach
                        </span>
                    </div>
                    @foreach (BowlingRecorder::GAMES as $game)
                        @error("proof{$game}") <p class="{{ $error }} mt-1">{{ $message }}</p> @enderror
                    @endforeach
                @endif

                {{-- Bowlers --}}
                @php $cols = 'grid grid-cols-[minmax(0,1fr)_4.25rem_4.25rem_3rem_1rem] items-center gap-1.5 sm:grid-cols-[minmax(0,1fr)_5.75rem_5.75rem_4.5rem_1.75rem] sm:gap-2.5'; @endphp
                <div class="mt-4 rounded-[4px] border border-[#1d1c21] bg-[#111014]">
                    <div class="{{ $cols }} px-3 pt-3 pb-1 font-cond text-[11px] font-bold tracking-[0.12em] text-bone-dim uppercase">
                        <span>Bowler</span><span class="text-center">Game 1</span><span class="text-center">Game 2</span><span class="text-center">Total</span><span></span>
                    </div>

                    @forelse ($team->players as $player)
                        @php
                            $finished = $board->isDone($player);
                            [$dLabel, $dClass] = $division($player);
                        @endphp
                        <div wire:key="row-{{ $player->id }}"
                             @class([
                                 $cols, 'border-t border-[#1d1c21] py-2.5 pr-1 pl-3',
                                 'bg-gradient-to-r from-[#3fbf7f]/[0.09] to-transparent to-40% shadow-[inset_3px_0_0_#3fbf7f]' => $finished && ! $player->is_out,
                                 'opacity-40' => $player->is_out,
                             ])>
                            <span class="flex min-w-0 items-center gap-1.5">
                                <span class="truncate font-cond text-base font-bold tracking-[0.02em] text-bone sm:text-[19px]">{{ $player->displayName() }}</span>
                                @if ($player->is_captain) <span class="flex-none" title="Captain">{!! $crown !!}</span> @endif
                                <span class="{{ $chip }} {{ $dClass }}">{{ $dLabel }}</span>
                                @if ($player->is_out) <span class="{{ $chip }} bg-[#331a1a] text-[#ff5a5f]">Out</span> @endif
                            </span>

                            @foreach (BowlingRecorder::GAMES as $game)
                                @if ($canScore && ($isAdmin || $tournament->bowlingGameOpen($game)))
                                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="3" placeholder="–"
                                           value="{{ $scores[$player->id][$game] ?? '' }}"
                                           wire:model.live.blur="scores.{{ $player->id }}.{{ $game }}"
                                           aria-label="{{ $player->displayName() }} game {{ $game }}"
                                           @class([
                                               'h-12 w-full rounded-[3px] border-[1.5px] bg-black text-center font-display text-2xl font-bold text-bone outline-none placeholder:text-bone-dim/40 focus:border-gold focus:shadow-[0_0_0_3px_rgba(201,165,78,0.18)] sm:text-[26px]',
                                               'border-[#ff5a5f]' => $errors->has("scores.{$player->id}.{$game}"),
                                               'border-[#4a3a22]' => ! $errors->has("scores.{$player->id}.{$game}"),
                                           ])>
                                @else
                                    <span @class([
                                        'flex h-12 items-center justify-center rounded-[3px] border font-display text-2xl font-bold',
                                        'border-dashed border-[#4a3a22] bg-[#050505] text-bone/40' => $canScore,
                                        'border-[#1c1c1c] bg-[#0d0d0d] text-bone' => ! $canScore,
                                    ]) @if ($canScore) title="Game {{ $game }} is locked" @endif>
                                        {{ $board->score($player, $game) ?? ($canScore ? '🔒' : '–') }}
                                    </span>
                                @endif
                            @endforeach

                            <span class="text-center font-display text-2xl font-bold text-gold sm:text-[26px]">
                                {{ $board->hasAny($player) ? $board->total($player) : '' }}
                            </span>
                            <span class="text-center text-lg text-[#3fbf7f]">{{ $finished ? '✓' : '' }}</span>

                            @foreach (BowlingRecorder::GAMES as $game)
                                @error("scores.{$player->id}.{$game}") <p class="{{ $error }} col-span-5">{{ $player->displayName() }}, game {{ $game }}: {{ $message }}</p> @enderror
                            @endforeach
                        </div>
                    @empty
                        <p class="border-t border-[#1d1c21] px-4 py-6 text-center font-cond text-sm text-bone-dim">No bowlers in this team yet.</p>
                    @endforelse
                </div>

                @if ($canScore && $proofs->isNotEmpty())
                    <h3 class="mt-6 mb-2 font-cond text-xs font-bold tracking-[0.16em] text-gold uppercase">Proof photos · only admins and the captain see these</h3>
                    <ul class="divide-y divide-[#1d1c21] rounded-[4px] border border-[#1d1c21] bg-[#111014] font-cond text-sm">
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

        {{-- ============================================================ standings --}}
        @if ($tab === 'standings')
            @php $live = $board->live(); @endphp

            <x-ui.section-head>Standings</x-ui.section-head>

            {{-- Live leader --}}
            <div class="rounded-[4px] border border-[#1d1c21] bg-[#111014] px-4 py-4">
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
                <span class="mt-4 block h-1.5 overflow-hidden rounded-full bg-black"><span class="block h-full rounded-full bg-gradient-to-r from-[#b8132a] to-gold" style="width: {{ $pct }}%"></span></span>
                <span class="mt-1.5 flex justify-between font-cond text-[11px] tracking-label text-bone-dim uppercase">
                    <span>{{ $live['entered'] }}/{{ $live['bowlers'] }} bowlers in</span><span>{{ $pct }}%</span>
                </span>
            </div>

            {{-- Teams --}}
            @php $teamRows = $board->teamRanking($rankBy); @endphp
            <div class="mt-8">
                @include('livewire.tournaments.partials.bowling-podium', [
                    'title' => 'Best team',
                    'subtitle' => $rankBy === 'average' ? 'Average pins per game' : 'Total pins, game 1 + 2',
                    'items' => collect($teamRows)->take(3)->map(fn ($row) => [
                        'rank' => $row['rank'],
                        'letter' => $letter($row['team']),
                        'name' => $row['team']->name,
                        'detail' => $row['done'].'/'.$row['bowlers'].' done'.($row['team']->lane ? ' · Lane '.$row['team']->lane : ''),
                        'value' => $rankBy === 'average' ? number_format($row['average'], 1) : $row['total'],
                    ])->all(),
                ])
            </div>

            <div class="mt-6 mb-3 flex flex-wrap items-center justify-between gap-2">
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

            <div class="overflow-x-auto rounded-[4px] border border-[#1d1c21] bg-[#111014]">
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
                        @foreach ($teamRows as $row)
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
            @foreach ([[Division::Men, 'Men'], [Division::Women, 'Women']] as [$div, $title])
                @php $ranked = $board->individuals($div); @endphp
                <div class="mt-8">
                    @include('livewire.tournaments.partials.bowling-podium', [
                        'title' => $title,
                        'subtitle' => 'Best total, game 1 + 2',
                        'items' => collect($ranked)->take(3)->map(fn ($row) => [
                            'rank' => $row['rank'],
                            'letter' => Str::upper(Str::substr($row['player']->displayName(), 0, 1)),
                            'name' => $row['player']->displayName(),
                            'detail' => $board->team($row['player']->tournament_team_id)?->name.' · '.($board->score($row['player'], 1) ?? '–').' + '.($board->score($row['player'], 2) ?? '–'),
                            'value' => $row['total'],
                        ])->all(),
                    ])

                    <div class="mt-1.5 rounded-[3px] border border-[#1d1c21] bg-[#111014] px-4 py-1.5">
                        @forelse (array_slice($ranked, 3) as $row)
                            <div class="flex items-center gap-3 border-b border-[#151515] py-2.5 last:border-b-0" wire:key="ind-{{ $row['player']->id }}">
                                <b class="w-6 flex-none text-center font-display text-xl font-bold text-[#6f6f6f]">{{ $row['rank'] }}</b>
                                <span class="min-w-0 flex-1">
                                    <b class="block truncate font-cond text-[17px] leading-tight font-bold text-white">{{ $row['player']->displayName() }}</b>
                                    <i class="mt-1 inline-block rounded-[5px] border border-gold/40 px-1.5 py-0.5 font-cond text-[10px] font-bold tracking-[0.14em] text-gold uppercase not-italic">
                                        {{ $board->team($row['player']->tournament_team_id)?->name }}
                                    </i>
                                </span>
                                <span class="flex gap-1.5">
                                    @foreach (BowlingRecorder::GAMES as $game)
                                        <span class="flex min-w-[38px] flex-col items-center rounded-[3px] border border-[#1c1c1c] bg-[#0d0d0d] px-1.5 py-1 font-cond text-[9px] leading-none font-bold tracking-[0.14em] text-[#777]">
                                            G{{ $game }}<b class="mt-0.5 font-display text-base leading-none tracking-normal text-[#e8e8e8]">{{ $board->score($row['player'], $game) ?? '–' }}</b>
                                        </span>
                                    @endforeach
                                </span>
                                <b class="w-12 flex-none text-right font-display text-[28px] leading-none font-bold text-gold">{{ $row['total'] }}</b>
                            </div>
                        @empty
                            <p class="py-3 font-cond text-sm text-bone-dim">{{ $ranked ? 'Only the top three so far.' : 'No scores yet.' }}</p>
                        @endforelse
                    </div>
                </div>
            @endforeach
        @endif
    </div>
</div>
