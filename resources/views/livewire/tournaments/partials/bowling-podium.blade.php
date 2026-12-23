{{--
    Top three on a podium, after the organisers' mockup. Static on purpose:
    viewers' pages refresh every 15s, and an entrance animation would replay
    on each refresh.

    $title, $subtitle, $items: list of ['rank', 'letter', 'name', 'detail', 'value'], best first.
--}}
@php
    $slots = [1 => $items[1] ?? null, 0 => $items[0] ?? null, 2 => $items[2] ?? null]; // shown 2 · 1 · 3
    $heights = [0 => 'h-[133px] sm:h-[190px]', 1 => 'h-[98px] sm:h-[140px]', 2 => 'h-[74px] sm:h-[105px]'];
    $tones = [
        1 => ['ring' => 'border-[#c9a54e] text-[#c9a54e] shadow-[0_0_24px_#c9a54e]', 'block' => 'from-[#c9a54e] to-[#a87500]', 'value' => 'text-[#c9a54e]'],
        2 => ['ring' => 'border-[#dfe3e8] text-[#dfe3e8] shadow-[0_0_24px_#dfe3e8]', 'block' => 'from-[#dfe3e8] to-[#737a85]', 'value' => 'text-[#dfe3e8]'],
        3 => ['ring' => 'border-[#e0954f] text-[#e0954f] shadow-[0_0_24px_#e0954f]', 'block' => 'from-[#e0954f] to-[#74401a]', 'value' => 'text-[#e0954f]'],
    ];
    $none = ['ring' => 'border-[#4a3a22] text-[#4a3a22]', 'block' => 'from-[#4a3a22] to-[#1c150e]', 'value' => 'text-[#4a3a22]'];
@endphp

<div class="relative overflow-hidden rounded-[4px] border border-[#3a2a14] bg-black px-2.5 pt-6">
    <div class="pointer-events-none absolute inset-x-0 top-0 h-2/3 bg-[radial-gradient(ellipse_at_50%_0,rgba(201,165,78,0.16),transparent_65%)]"></div>
    <h3 class="relative text-center font-display text-2xl font-bold tracking-[0.1em] text-gold uppercase [text-shadow:0_0_18px_rgba(201,165,78,0.5)] sm:text-3xl">{{ $title }}</h3>
    <p class="relative mb-2 text-center font-cond text-xs font-bold tracking-[0.16em] text-bone-dim uppercase">{{ $subtitle }}</p>

    <div class="relative grid grid-cols-[1fr_1.18fr_1fr] items-end gap-2">
        @foreach ($slots as $place => $item)
            @php $tone = $item ? $tones[min($item['rank'], 3)] : $none; @endphp
            <div class="flex min-w-0 flex-col items-center">
                <div class="flex max-w-full flex-col items-center px-0.5">
                    @if ($item && $item['rank'] === 1)
                        <span class="text-3xl leading-none text-[#ffd54a] drop-shadow-[0_0_10px_#c9a54e] sm:text-5xl">♛</span>
                    @endif
                    <span @class([
                        'flex items-center justify-center rounded-full border-4 bg-[radial-gradient(circle_at_35%_30%,#3d2c1d,#120d09)] font-display font-bold',
                        $tone['ring'],
                        'h-[68px] w-[68px] text-4xl sm:h-[98px] sm:w-[98px] sm:text-5xl' => $place === 0,
                        'h-[55px] w-[55px] text-[28px] sm:h-[78px] sm:w-[78px] sm:text-[40px]' => $place !== 0,
                        '!shadow-none' => ! $item,
                    ])>{{ $item['letter'] ?? '?' }}</span>
                    <span class="mt-2 max-w-full truncate text-center font-display text-base font-bold tracking-[0.04em] text-bone uppercase sm:text-[22px]">{{ $item['name'] ?? '–' }}</span>
                    <span class="max-w-full truncate text-center font-cond text-[10px] font-bold tracking-[0.04em] text-bone-dim sm:text-[13px]">{{ $item['detail'] ?? 'not yet' }}</span>
                    <span @class([
                        'mt-0.5 mb-2 font-display font-bold',
                        $tone['value'],
                        'text-4xl sm:text-5xl' => $place === 0,
                        'text-[28px] sm:text-[40px]' => $place !== 0,
                    ])>{{ $item['value'] ?? '–' }}</span>
                </div>
                <div class="{{ $heights[$place] }} flex w-full justify-center rounded-t-xl bg-gradient-to-b {{ $tone['block'] }} pt-1.5 font-display text-6xl leading-none font-bold text-black/35 shadow-[inset_0_4px_0_rgba(255,255,255,0.4)] sm:text-[84px]">
                    {{ $item['rank'] ?? $place + 1 }}
                </div>
            </div>
        @endforeach
    </div>
</div>
