@props(['name', 'size' => 20])
<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" {{ $attributes }}>
@switch($name)
    @case('tag') <path d="M3 3h8l10 10-8 8L3 11V3Z"/><circle cx="7.5" cy="7.5" r="1"/> @break
    @case('grid') <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/> @break
    @case('book') <path d="M5 19a2 2 0 0 1 2-2h13M7 3h13v18H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path d="M9 8h7m-7 4h7"/> @break
    @case('wallet') <rect x="3" y="5" width="18" height="15" rx="3"/><path d="M3 9h18m0 3h-6v4h6m-4-2h.01"/> @break
    @case('goal') <path d="M18 8a8 8 0 1 0 1 8M12 21a9 9 0 1 1 9-9m-5-4 4-4m0 0v4m0-4h-4"/><circle cx="12" cy="12" r="3"/> @break
    @case('bot') <rect x="4" y="7" width="16" height="13" rx="3"/><path d="M12 7V3m-3 10h.01m6 0h.01m-6 4h6M2 12v4m20-4v4"/> @break
    @case('users') <circle cx="9" cy="7" r="3"/><path d="M3 20v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2m2-6a4 4 0 0 1 4 4v2M16 4a3 3 0 0 1 0 6"/> @break
    @case('plus') <circle cx="12" cy="12" r="9"/><path d="M8 12h8m-4-4v8"/> @break
    @case('transfer') <path d="M3 8h17m-5-5 5 5-5 5m6 3H4m5-5-5 5 5 5"/> @break
    @case('down') <path d="M12 4v15m-6-6 6 6 6-6"/> @break
    @case('up') <path d="M12 20V5m-6 6 6-6 6 6"/> @break
    @case('calendar') <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/> @break
    @case('download') <path d="M12 3v12m-5-5 5 5 5-5m3 5v5H4v-5"/> @break
    @case('lock') <rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/> @break
    @default <path d="M5 12h14m-6-6 6 6-6 6"/>
@endswitch
</svg>
