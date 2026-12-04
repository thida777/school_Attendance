{{--
    The admin's answer to a teacher's change request, as a card: green = approved, red = rejected.
    @include('attendance._answer_card', ['answer' => $correction])   ($correction->record->session must be loaded)
--}}
@php
    $km = app()->getLocale() === 'km';
    $session = $answer->record->session;
    $approved = $answer->status === \App\Models\AttendanceCorrection::APPROVED;
    $statusBadge = fn ($status) => $status === 'present'
        ? '<span class="badge badge-soft badge-success badge-sm">'.e(__('Present')).'</span>'
        : '<span class="badge badge-soft badge-error badge-sm">'.e(__('Absent')).'</span>';
@endphp
<div @class(['rounded-box border p-4 text-start', 'border-success/30 bg-success/5' => $approved, 'border-error/30 bg-error/5' => ! $approved])>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
        <span @class(['badge gap-1', 'badge-success' => $approved, 'badge-error' => ! $approved])>
            <i data-lucide="{{ $approved ? 'circle-check' : 'circle-x' }}" class="size-3.5"></i>{{ $approved ? __('Approved') : __('Rejected') }}
        </span>
        <span class="font-semibold">{{ $km ? $answer->record->student->name_km : $answer->record->student->name_latin }}</span>
        <span class="text-sm opacity-60">{{ $session->schoolClass->name }} · {{ $km ? $session->subject->name_km : $session->subject->name_en }} · {{ $session->date->translatedFormat('D j M') }} · {{ __('Period') }} {{ $session->period }}</span>
    </div>
    <dl class="mt-3 grid grid-cols-[auto_1fr] items-baseline gap-x-4 gap-y-2 text-sm">
        <dt class="opacity-60">{{ __('You asked') }}</dt>
        <dd class="flex flex-wrap items-center gap-1.5">
            {!! $statusBadge($answer->old_status) !!} <i data-lucide="arrow-right" class="size-3.5 opacity-60"></i> {!! $statusBadge($answer->new_status) !!}
            <span class="opacity-80">“{{ $answer->reason }}”</span>
        </dd>
        <dt class="opacity-60">{{ __("Admin's reason") }}</dt>
        <dd>
            @if ($answer->decision_note)
                <span class="font-medium">“{{ $answer->decision_note }}”</span>
            @else
                <span class="italic opacity-50">{{ __('No note') }}</span>
            @endif
            <div class="mt-0.5 text-xs opacity-60">— {{ $answer->decidedBy?->name ?? __('Admin') }} · {{ $answer->decided_at?->translatedFormat('D j M, H:i') }}</div>
        </dd>
    </dl>
</div>
