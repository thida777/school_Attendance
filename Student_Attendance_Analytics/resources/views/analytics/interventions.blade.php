@extends('layouts.app')

@section('title', __('Interventions'))

@php
    use App\Models\Intervention;
    use App\Support\Risk;
    $km = app()->getLocale() === 'km';
    $name = fn ($s) => $km ? $s->name_km : $s->name_latin;
    // Written out in full so Tailwind finds these classes
    $riskDot = ['critical' => 'bg-error', 'high' => 'bg-warning', 'medium' => 'bg-info'];
    $resultBadge = ['improved' => 'badge-success', 'none' => 'badge-ghost', 'declined' => 'badge-error'];
    $resultLabel = ['improved' => __('Improved'), 'none' => __('No clear change'), 'declined' => __('Declined')];
    $formOpen = $openForm || session('duplicate') || ($errors->any() && old('_modal') === 'intervention-form');
    $closeOpen = $errors->any() && old('_modal') === 'close-form';
    $signed = fn (?float $n) => $n === null ? '—' : ($n > 0 ? '+' : ($n < 0 ? '−' : '')).number_format(abs($n), 1);
@endphp

@section('content')
    {{-- Two numbers: the work to do now, and whether the follow-ups help --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <a href="{{ route('interventions', ['tab' => 'due']) }}" class="stats bg-base-100 border-base-300 border transition hover:shadow-md">
            <div class="stat">
                <div class="stat-figure" style="--chip: var(--color-error)"><i data-lucide="calendar-clock"></i></div>
                <div class="stat-title">{{ __('To measure now') }}</div>
                <div @class(['stat-value', 'text-error' => $counts['due'] > 0])>{{ $counts['due'] }}</div>
                <div class="stat-desc">{{ __('the follow-up day has come') }}</div>
            </div>
        </a>
        <a href="{{ route('interventions', ['tab' => 'done']) }}" class="stats bg-base-100 border-base-300 border transition hover:shadow-md">
            <div class="stat">
                <div class="stat-figure" style="--chip: var(--color-success)"><i data-lucide="trending-up"></i></div>
                <div class="stat-title">{{ __('It worked') }}</div>
                <div class="stat-value">{{ $counts['improved'] }} / {{ $counts['closed'] }}</div>
                <div class="stat-desc">
                    @if ($counts['average'] !== null)
                        {{ __(':points points on average, before → after', ['points' => $signed($counts['average'])]) }}
                    @else
                        {{ __('no measured follow-ups yet') }}
                    @endif
                </div>
            </div>
        </a>
    </div>

    <div class="card bg-base-100 border-base-300 border" data-list>
        <div class="card-body gap-4">
            {{-- Tabs + add --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div role="tablist" class="tabs tabs-box">
                    @foreach (['due' => __('To measure'), 'waiting' => __('Waiting'), 'done' => __('Done')] as $key => $label)
                        <a role="tab" href="{{ route('interventions', array_filter([...$filters, 'tab' => $key])) }}"
                           @class(['tab gap-2', 'tab-active' => $tab === $key])>
                            {{ $label }}
                            <span @class(['badge badge-sm', 'badge-error' => $key === 'due' && $tabCounts[$key] > 0, 'badge-ghost' => ! ($key === 'due' && $tabCounts[$key] > 0)])>{{ $tabCounts[$key] }}</span>
                        </a>
                    @endforeach
                </div>
                <button class="btn btn-primary" onclick="document.getElementById('intervention-form').showModal()">
                    <i data-lucide="plus" class="size-4"></i>{{ __('Add follow-up') }}
                </button>
            </div>

            {{-- Search + help --}}
            <div class="flex flex-wrap items-center justify-between gap-2">
                <form method="GET" action="{{ route('interventions') }}" class="flex flex-wrap gap-2" data-auto-submit>
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    @isset($filters['student'])<input type="hidden" name="student" value="{{ $filters['student'] }}">@endisset
                    <label class="input w-full sm:w-64">
                        <i data-lucide="search" class="size-4 opacity-50"></i>
                        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Search name or student code') }}" />
                    </label>
                </form>
                <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('how-it-works').showModal()">
                    <i data-lucide="circle-help" class="size-4"></i>{{ __('How it works?') }}
                </button>
            </div>

            @if ($selected)
                <div class="flex items-center gap-2 text-sm">
                    <span class="opacity-60">{{ __('Showing follow-ups for') }}</span>
                    <a href="{{ route('students.show', $selected) }}" class="link link-hover font-semibold">{{ $name($selected) }} · {{ $selected->schoolClass->name }}</a>
                    <a href="{{ route('interventions', array_filter([...$filters, 'student' => null])) }}" class="btn btn-ghost btn-xs btn-circle" aria-label="{{ __('Show everyone') }}">
                        <i data-lucide="x" class="size-4"></i>
                    </a>
                </div>
            @endif

            @if ($interventions->isEmpty())
                <div class="py-12 text-center">
                    <i data-lucide="{{ $tab === 'due' ? 'circle-check' : 'hand-heart' }}" class="mx-auto size-10 opacity-40"></i>
                    <p class="mt-2 font-medium">
                        @if (! empty($filters['q']))
                            {{ __('No follow-ups match this search.') }}
                        @else
                            {{ ['due' => __('Nothing to measure today.'), 'waiting' => __('No follow-ups waiting.'), 'done' => __('No measured follow-ups yet.')][$tab] }}
                        @endif
                    </p>
                    <p class="text-sm opacity-60">{{ __('Start from the At-Risk list: press Follow up next to a student.') }}</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>{{ __('Student') }}</th><th>{{ __('Action') }}</th>
                                <th>{{ $tab === 'done' ? __('Measured on') : __('Check on') }}</th>
                                <th>{{ __('Result') }}</th><th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($interventions as $item)
                                @php
                                    $result = $item->result();
                                    $s = $item->student;
                                    $days = $item->follow_up_date ? (int) today()->diffInDays($item->follow_up_date) : null;
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('students.show', $s) }}" class="link link-hover font-medium">{{ $name($s) }}</a>
                                        <div class="text-xs opacity-60">{{ $s->schoolClass->name }}</div>
                                    </td>
                                    <td>
                                        <div class="whitespace-nowrap">{{ $item->actionLabel() }}</div>
                                        <div class="text-xs opacity-60">{{ $item->action_date->translatedFormat('j M') }} · {{ $item->createdBy->name }}</div>
                                        @if ($item->notes)
                                            <div class="mt-1 max-w-xs text-xs opacity-70">{{ $item->notes }}</div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap">
                                        @if ($tab === 'done')
                                            {{ $item->closed_at?->translatedFormat('j M') ?? '—' }}
                                        @else
                                            <span @class(['text-error font-medium' => $tab === 'due'])>{{ $item->follow_up_date?->translatedFormat('j M') ?? '—' }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($tab === 'due')
                                            <button class="btn btn-sm btn-primary"
                                                data-form-dialog="close-form" data-action="{{ route('interventions.close', $item) }}" data-method="POST"
                                                data-title="{{ __('Measure the result: :name', ['name' => $name($s)]) }}">
                                                <i data-lucide="ruler" class="size-4"></i>{{ __('Measure') }}
                                            </button>
                                        @elseif ($tab === 'waiting')
                                            <span class="text-sm whitespace-nowrap opacity-60">
                                                {{ $days === null ? __('No date') : trans_choice('in :count day|in :count days', $days) }}
                                            </span>
                                        @else
                                            <div class="flex flex-wrap items-center gap-2 whitespace-nowrap">
                                                <span class="tabular-nums">
                                                    {{ $item->rate_before !== null ? number_format($item->rate_before, 1).'%' : '—' }} →
                                                    {{ $item->rate_after !== null ? number_format($item->rate_after, 1).'%' : '—' }}
                                                </span>
                                                @if ($result)
                                                    <span class="badge badge-sm {{ $resultBadge[$result] }}" title="{{ $resultLabel[$result] }}">
                                                        {{ ['improved' => '▲', 'declined' => '▼', 'none' => '•'][$result] }} {{ $signed($item->change()) }}
                                                    </span>
                                                @endif
                                            </div>
                                            @if ($item->outcome)
                                                <div class="mt-1 max-w-xs text-xs opacity-70">{{ $item->outcome }}</div>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        <button class="btn btn-ghost btn-sm btn-square text-error" aria-label="{{ __('Delete') }}"
                                            data-delete="{{ route('interventions.destroy', $item) }}" data-name="{{ $item->actionLabel() }} · {{ $name($s) }}">
                                            <i data-lucide="trash-2" class="size-4"></i>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $interventions->links('partials.pagination') }}
            @endif
        </div>
    </div>

    {{-- How it works: the loop, and how the result is worked out --}}
    <dialog id="how-it-works" class="modal">
        <div class="modal-box max-w-2xl">
            <h3 class="text-lg font-semibold">{{ __('How it works?') }}</h3>
            <ul class="steps steps-horizontal mt-4 w-full text-xs">
                <li class="step step-primary">{{ __('Detect') }}</li>
                <li class="step step-primary">{{ __('Act') }}</li>
                <li class="step step-primary">{{ __('Measure') }}</li>
                <li class="step step-primary">{{ __('Evaluate') }}</li>
                <li class="step">{{ __('Improve') }}</li>
            </ul>
            <ol class="mt-4 list-decimal space-y-1 ps-5 text-sm">
                <li>{{ __('The At-Risk list finds students who miss school.') }}</li>
                <li>{{ __('You do something (a call, a message, a visit) and add it here as a follow-up.') }}</li>
                <li>{{ __('About 2 weeks later it moves to “To measure”: press Measure.') }}</li>
                <li>{{ __('“Done” shows if attendance went up or down after the action.') }}</li>
            </ol>
            <div role="alert" class="alert alert-soft alert-info mt-4 text-sm">
                <i data-lucide="info" class="size-5"></i>
                <span>{{ __('Before = rate in the 10 school days before the action. After = the 10 school days after. Improved = +5 points or more; Declined = −5 or less. The result shows a change, not proof that the action caused it.') }}</span>
            </div>
            <div class="modal-action">
                <button type="button" class="btn" onclick="this.closest('dialog').close()">{{ __('Close') }}</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>{{ __('Close') }}</button></form>
    </dialog>

    {{-- Add a follow-up --}}
    <dialog id="intervention-form" class="modal" @if ($formOpen) data-reopen @endif>
        <div class="modal-box max-w-xl">
            <h3 class="text-lg font-semibold">{{ __('Add follow-up') }}</h3>
            <form method="POST" action="{{ route('interventions.store') }}" class="mt-2 grid grid-cols-1 gap-x-4 sm:grid-cols-2">
                @csrf
                <input type="hidden" name="_modal" value="intervention-form">
                @if (session('duplicate'))
                    {{-- The same action is still open for this student: save again only if the user says so --}}
                    <div role="alert" class="alert alert-warning alert-soft mt-2 text-sm sm:col-span-2">
                        <i data-lucide="copy" class="size-5"></i>
                        <span>{{ session('duplicate') }}</span>
                        <button name="confirm_duplicate" value="1" class="btn btn-sm btn-warning">{{ __('Save anyway') }}</button>
                    </div>
                @endif
                @php $current = (string) old('student_id', $selected?->id ?? ''); @endphp
                <fieldset class="fieldset sm:col-span-2">
                    <legend class="fieldset-legend">{{ __('Student') }}</legend>
                    <select name="student_id" @class(['select w-full', 'select-error' => $errors->has('student_id')]) required data-picker data-filter data-icon="user">
                        <option value="">{{ __('Choose a student') }}</option>
                        @foreach ($students as $s)
                            @php $level = $risks->get($s->id)?->level; @endphp
                            <option value="{{ $s->id }}" @selected($current === (string) $s->id)
                                @isset($riskDot[$level]) data-dot="{{ $riskDot[$level] }}" data-hint="{{ \App\Support\Risk::label($level) }} · {{ $risks->get($s->id)->rate }}%" @endisset>
                                {{ $name($s) }} · {{ $s->schoolClass->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('student_id')<p class="label text-error whitespace-normal" data-error>{{ $message }}</p>@enderror
                    @if ($selected && ($r = $risks->get($selected->id)) && $r->action())
                        <p class="label whitespace-normal">{{ __('Suggested') }}: {{ __($r->action()) }}</p>
                    @endif
                </fieldset>

                @include('partials.field', ['name' => 'action', 'label' => __('Action'), 'span' => true, 'icon' => 'hand-heart',
                    'options' => array_map(fn ($label) => __($label), Intervention::ACTIONS)])

                <fieldset class="fieldset">
                    <legend class="fieldset-legend">{{ __('Action date') }}</legend>
                    <input type="date" name="action_date" value="{{ old('action_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}"
                        @class(['input w-full', 'input-error' => $errors->has('action_date')]) required data-date-picker />
                    @error('action_date')<p class="label text-error whitespace-normal" data-error>{{ $message }}</p>@enderror
                </fieldset>
                <fieldset class="fieldset">
                    <legend class="fieldset-legend">{{ __('Follow-up date') }} <span class="font-normal opacity-60">({{ __('optional') }})</span></legend>
                    <input type="date" name="follow_up_date" value="{{ old('follow_up_date', ($d = today()->addDays(14))->isSunday() ? $d->addDay()->toDateString() : $d->toDateString()) }}"
                        @class(['input w-full', 'input-error' => $errors->has('follow_up_date')]) data-date-picker data-clearable />
                    @error('follow_up_date')<p class="label text-error whitespace-normal" data-error>{{ $message }}</p>@enderror
                    <p class="label whitespace-normal">{{ __('About 2 weeks later, to see if attendance changed.') }}</p>
                </fieldset>

                <fieldset class="fieldset sm:col-span-2">
                    <legend class="fieldset-legend">{{ __('Notes') }} <span class="font-normal opacity-60">({{ __('optional') }})</span></legend>
                    <textarea name="notes" rows="3" maxlength="1000" class="textarea w-full" placeholder="{{ __('e.g. Mother says he helps on the farm on Mondays.') }}">{{ old('notes') }}</textarea>
                </fieldset>

                <div class="modal-action sm:col-span-2">
                    <button type="button" class="btn" onclick="this.closest('dialog').close()">{{ __('Cancel') }}</button>
                    <button class="btn btn-primary">{{ __('Save follow-up') }}</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button>{{ __('Close') }}</button></form>
    </dialog>

    {{-- Measure and close (filled by the Measure button) --}}
    <dialog id="close-form" class="modal" @if ($closeOpen) data-reopen @endif>
        <div class="modal-box">
            <h3 class="text-lg font-semibold" data-dialog-title>{{ old('_title', __('Measure the result')) }}</h3>
            <p class="mt-1 text-sm opacity-70">{{ __('The system works out the rate in the 10 school days after the action and closes the follow-up.') }}</p>
            <form method="POST" action="{{ old('_action', '') }}" class="mt-2" data-dialog-form>
                @csrf
                <input type="hidden" name="_method" value="POST">
                <input type="hidden" name="_action" value="{{ old('_action') }}">
                <input type="hidden" name="_title" value="{{ old('_title') }}">
                <input type="hidden" name="_modal" value="close-form">
                <fieldset class="fieldset">
                    <legend class="fieldset-legend">{{ __('What happened?') }} <span class="font-normal opacity-60">({{ __('optional') }})</span></legend>
                    <textarea name="outcome" rows="3" maxlength="1000" class="textarea w-full" placeholder="{{ __('e.g. Parent came to school; the student is back every day.') }}">{{ old('outcome') }}</textarea>
                    @error('outcome')<p class="label text-error whitespace-normal" data-error>{{ $message }}</p>@enderror
                </fieldset>
                <div class="modal-action">
                    <button type="button" class="btn" onclick="this.closest('dialog').close()">{{ __('Cancel') }}</button>
                    <button class="btn btn-primary"><i data-lucide="ruler" class="size-4"></i>{{ __('Measure and close') }}</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button>{{ __('Close') }}</button></form>
    </dialog>
@endsection
