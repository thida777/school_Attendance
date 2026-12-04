{{--
    The admin's answer to a change request, for the teacher:
    @include('attendance._decision', ['decision' => $correction, 'new' => true])
    Approved (green) or Rejected (red), the admin's note under it; who and when on hover.
--}}
@php
    $approved = $decision->status === \App\Models\AttendanceCorrection::APPROVED;
    $who = $decision->decidedBy?->name ?? __('Admin');
    $when = $decision->decided_at?->translatedFormat('D j M Y, H:i');
@endphp
<div class="max-w-xs text-start" title="{{ $approved ? __('Approved by :name', ['name' => $who]) : __('Rejected by :name', ['name' => $who]) }} · {{ $when }}">
    <div class="flex items-center gap-1.5">
        <span @class(['badge badge-soft gap-1', 'badge-success' => $approved, 'badge-error' => ! $approved])>
            <i data-lucide="{{ $approved ? 'circle-check' : 'circle-x' }}" class="size-3.5"></i>{{ $approved ? __('Approved') : __('Rejected') }}
        </span>
        @if ($new ?? false)
            <span class="badge badge-primary badge-sm">{{ __('New') }}</span>
        @endif
    </div>
    @if ($decision->decision_note)
        <div class="mt-0.5 text-xs whitespace-normal opacity-70">“{{ $decision->decision_note }}”</div>
    @endif
</div>
