{{--
    The admin's answer to a change request, on the teacher's history row:
    @include('attendance._decision', ['decision' => $correction, 'new' => true])
    One line: Approved (green) or Rejected (red), a 💬 icon when there is a reason, and a small "New".
    Hover shows the reason; a click or tap opens the full answer card in a small window.
--}}
@php
    $approved = $decision->status === \App\Models\AttendanceCorrection::APPROVED;
    $label = $approved ? __('Approved') : __('Rejected');
    $hint = __("Admin's reason").': '.($decision->decision_note ? '“'.$decision->decision_note.'”' : __('No note'));
@endphp
<button type="button" class="flex cursor-pointer items-center gap-1.5" title="{{ $hint }}" aria-label="{{ $label }}. {{ $hint }}"
        onclick="this.nextElementSibling.showModal()">
    <span @class(['badge badge-soft gap-1', 'badge-success' => $approved, 'badge-error' => ! $approved])>
        <i data-lucide="{{ $approved ? 'circle-check' : 'circle-x' }}" class="size-3.5"></i>{{ $label }}
        @if ($decision->decision_note)
            <i data-lucide="message-square-text" class="size-3.5 opacity-80"></i>
        @endif
    </span>
    @if ($new ?? false)
        <span class="badge badge-primary badge-xs">{{ __('New') }}</span>
    @endif
</button>
<dialog class="modal">
    <div class="modal-box max-w-lg p-4 whitespace-normal">
        @include('attendance._answer_card', ['answer' => $decision])
        <div class="modal-action mt-3">
            <form method="dialog"><button class="btn btn-sm">{{ __('Close') }}</button></form>
        </div>
    </div>
    <form method="dialog" class="modal-backdrop"><button>{{ __('Close') }}</button></form>
</dialog>
