@extends('layouts.app')

@section('title', __('Classes'))

@php
    use App\Support\Risk;
    $dialogOpen = $errors->any() && old('_modal') === 'class-form';
    $teacherOptions = ['' => __('No homeroom teacher yet')] + $teachers->pluck('name', 'id')->all();
@endphp

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm opacity-60">
            {{ __(':count classes', ['count' => $classes->count()]) }}
            @if ($classes->isNotEmpty()) · {{ __('grades :from to :to', ['from' => $classes->min('grade'), 'to' => $classes->max('grade')]) }} @endif
            @if ($year) · {{ __('academic year :name', ['name' => $year->name]) }} @endif
        </p>
        <button class="btn btn-primary" data-form-dialog="class-form" data-action="{{ route('classes.store') }}" data-method="POST" data-title="{{ __('Add class') }}">
            <i data-lucide="plus" class="size-4"></i>{{ __('Add class') }}
        </button>
    </div>

    @if ($classes->isEmpty())
        <div class="card bg-base-100 border-base-300 border">
            <div class="card-body py-12 text-center">
                <i data-lucide="school" class="mx-auto size-10 opacity-40"></i>
                <p class="mt-2 font-medium">{{ __('No classes yet.') }}</p>
                <p class="text-sm opacity-60">{{ __('Add the first class with the button above.') }}</p>
            </div>
        </div>
    @else
        @php
            $byGrade = $classes->groupBy('grade');
            // Words the search box looks in: class name, room and homeroom teacher (Latin and Khmer)
            $searchText = fn ($class) => mb_strtolower(trim(implode(' ', [
                $class->name, $class->room, $class->homeroomTeacher?->name, $class->homeroomTeacher?->name_km,
            ])));
        @endphp

        @php $riskyClasses = $classes->filter(fn ($c) => ($atRisk[$c->id] ?? 0) > 0)->count(); @endphp

        {{-- Toolbar: search, sort, Cards / List, grade chips and "at risk only". Everything works in the browser, no reload. --}}
        <div class="card bg-base-100 border-base-300 border" id="class-tools">
            <div class="card-body gap-3 p-4">
                <div class="flex flex-wrap items-center gap-2">
                    <label class="input min-w-0 grow basis-60">
                        <i data-lucide="search" class="size-4 opacity-50"></i>
                        <input type="search" id="class-search" placeholder="{{ __('Search class, room or teacher') }}" aria-label="{{ __('Search class, room or teacher') }}">
                    </label>
                    <select id="class-sort" class="select w-auto" aria-label="{{ __('Sort') }}" data-picker data-icon="arrow-up-down">
                        <option value="name">{{ __('Sort: Name') }}</option>
                        <option value="rate">{{ __('Sort: Lowest attendance first') }}</option>
                        <option value="risk">{{ __('Sort: Most students at risk') }}</option>
                    </select>
                    <div class="join" role="group" aria-label="{{ __('View') }}">
                        <button type="button" class="btn btn-square join-item btn-active" data-view="cards" aria-pressed="true" title="{{ __('Show as cards') }}" aria-label="{{ __('Show as cards') }}">
                            <i data-lucide="layout-grid" class="size-4"></i>
                        </button>
                        <button type="button" class="btn btn-square join-item" data-view="list" aria-pressed="false" title="{{ __('Show as list') }}" aria-label="{{ __('Show as list') }}">
                            <i data-lucide="list" class="size-4"></i>
                        </button>
                    </div>
                </div>

                {{-- Grade chips: one line; on a phone they scroll sideways --}}
                <div class="-mx-1 flex gap-2 overflow-x-auto px-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" role="tablist" aria-label="{{ __('Grade') }}">
                    <button type="button" role="tab" class="btn btn-sm shrink-0 rounded-full" aria-selected="true" data-grade="">
                        {{ __('All') }}<span class="badge badge-sm" data-chip-count>{{ $classes->count() }}</span>
                    </button>
                    @foreach ($byGrade as $grade => $group)
                        <button type="button" role="tab" class="btn btn-sm shrink-0 rounded-full" aria-selected="false" data-grade="{{ $grade }}">
                            {{ __('Grade :grade', ['grade' => $grade]) }}<span class="badge badge-sm" data-chip-count>{{ $group->count() }}</span>
                        </button>
                    @endforeach
                </div>

                <label class="flex w-fit cursor-pointer items-center gap-2 text-sm">
                    <input type="checkbox" id="class-risky" class="toggle toggle-sm toggle-error" @disabled($riskyClasses === 0)>
                    <span>{{ __('Only classes with students at risk') }}</span>
                    <span class="badge badge-sm badge-soft badge-error">{{ $riskyClasses }}</span>
                </label>
            </div>
        </div>

        {{-- Cards view: one card per class, grouped under a heading per grade --}}
        <div data-view-panel="cards" class="space-y-6">
            @foreach ($byGrade as $grade => $group)
                <section data-grade-group="{{ $grade }}">
                    <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold opacity-70">
                        <i data-lucide="layers" class="size-4"></i>{{ __('Grade :grade', ['grade' => $grade]) }}
                        <span class="badge badge-sm badge-ghost">{{ $group->count() }}</span>
                    </h2>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3" data-grade-grid>
                        @foreach ($group as $class)
                            @php $rate = Risk::rate($class->records_present, $class->records_total); @endphp
                            <div class="card bg-base-100 border-base-300 border" data-class-item data-grade="{{ $class->grade }}" data-search="{{ $searchText($class) }}"
                                data-order="{{ $loop->parent->index * 1000 + $loop->index }}" data-rate="{{ $rate ?? '' }}" data-risk="{{ $atRisk[$class->id] ?? 0 }}">
                                <div class="card-body">
                                    <div>
                                        <h3 class="card-title">{{ $class->name }}</h3>
                                        <p class="text-sm opacity-60">{{ __('Grade') }} {{ $class->grade }}@if ($class->room) · {{ __('Room') }} {{ $class->room }}@endif</p>
                                    </div>
                                    @include('partials.class-rate', [
                                        'rate' => $rate,
                                        'atRisk' => $atRisk[$class->id] ?? 0,
                                        'riskLink' => route('students.index', ['class' => $class->id]),
                                    ])
                                    <dl class="mt-3 grid grid-cols-2 gap-y-1 text-sm">
                                        <dt class="opacity-60">{{ __('Homeroom teacher') }}</dt>
                                        <dd class="text-right">{{ $class->homeroomTeacher?->name ?? '—' }}</dd>
                                        <dt class="opacity-60">{{ __('Students') }}</dt>
                                        <dd class="text-right">{{ __(':count (:girls girls)', ['count' => $class->students_count, 'girls' => $class->girls_count]) }}</dd>
                                    </dl>
                                    <div class="card-actions mt-2 items-center justify-end">
                                        @include('classes.partials.edit-delete', ['class' => $class, 'last' => 'me-auto'])
                                        <a href="{{ route('students.index', ['class' => $class->id]) }}" class="btn btn-sm">{{ __('Students') }}</a>
                                        <a href="{{ route('attendance.take') }}" class="btn btn-sm">{{ __('Take attendance') }}</a>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
            {{-- Sorted by attendance or by risk: all the cards in one grid, without the grade headings --}}
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3" data-flat-grid hidden></div>
        </div>

        {{-- List view: one row per class, to see and compare many classes at once --}}
        <div data-view-panel="list" class="card bg-base-100 border-base-300 border" hidden>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('Class') }}</th>
                            <th>{{ __('Grade') }}</th>
                            <th>{{ __('Room') }}</th>
                            <th>{{ __('Homeroom teacher') }}</th>
                            <th>{{ __('Students') }}</th>
                            <th class="w-56">{{ __('Attendance') }}</th>
                            <th>{{ __('At risk') }}</th>
                            <th><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($classes as $class)
                            @php
                                $rate = Risk::rate($class->records_present, $class->records_total);
                                $risky = $atRisk[$class->id] ?? 0;
                                $textColour = ['success' => 'text-success', 'warning' => 'text-warning', 'error' => 'text-error'][Risk::tone($rate)] ?? '';
                            @endphp
                            <tr data-class-item data-grade="{{ $class->grade }}" data-search="{{ $searchText($class) }}"
                                data-order="{{ $loop->index }}" data-rate="{{ $rate ?? '' }}" data-risk="{{ $risky }}">
                                <td>
                                    <a href="{{ route('students.index', ['class' => $class->id]) }}" class="font-semibold hover:underline">{{ $class->name }}</a>
                                </td>
                                <td>{{ $class->grade }}</td>
                                <td>{{ $class->room ?: '—' }}</td>
                                <td>{{ $class->homeroomTeacher?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap">{{ __(':count (:girls girls)', ['count' => $class->students_count, 'girls' => $class->girls_count]) }}</td>
                                <td>
                                    @if ($rate === null)
                                        <span class="text-sm opacity-60">{{ __('No attendance taken yet') }}</span>
                                    @else
                                        <div class="flex items-center gap-3">
                                            <progress class="progress {{ Risk::progress($rate) }} w-24" value="{{ $rate }}" max="100"></progress>
                                            <span class="{{ $textColour }} font-semibold tabular-nums">{{ $rate }}%</span>
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @if ($risky > 0)
                                        <a href="{{ route('students.index', ['class' => $class->id]) }}" class="badge badge-soft badge-error gap-1 whitespace-nowrap">
                                            <i data-lucide="triangle-alert" class="size-3.5"></i>{{ $risky }}
                                        </a>
                                    @else
                                        <span class="badge badge-soft badge-success"><i data-lucide="circle-check" class="size-3.5"></i></span>
                                    @endif
                                </td>
                                <td>
                                    <div class="flex items-center justify-end">
                                        @include('classes.partials.edit-delete', ['class' => $class, 'last' => ''])
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div id="class-empty" class="card bg-base-100 border-base-300 border" hidden>
            <div class="card-body py-10 text-center">
                <i data-lucide="search-x" class="mx-auto size-8 opacity-40"></i>
                <p class="mt-1 text-sm opacity-70">{{ __('No class matches your search.') }}</p>
            </div>
        </div>
    @endif

    {{-- Add / edit class --}}
    <dialog id="class-form" class="modal" @if ($dialogOpen) data-reopen @endif>
        <div class="modal-box max-w-lg">
            <h3 class="text-lg font-semibold" data-dialog-title>{{ old('_title', __('Add class')) }}</h3>
            <form method="POST" action="{{ old('_action', route('classes.store')) }}" class="mt-2 grid grid-cols-1 gap-x-4 sm:grid-cols-2" data-dialog-form>
                @csrf
                <input type="hidden" name="_method" value="{{ old('_method', 'POST') }}">
                <input type="hidden" name="_action" value="{{ old('_action', route('classes.store')) }}">
                <input type="hidden" name="_title" value="{{ old('_title', __('Add class')) }}">
                <input type="hidden" name="_modal" value="class-form">

                @include('partials.field', ['name' => 'name', 'label' => __('Class name'), 'placeholder' => '10C'])
                @include('partials.field', ['name' => 'grade', 'label' => __('Grade'), 'options' => [7 => '7', 8 => '8', 9 => '9', 10 => '10', 11 => '11', 12 => '12']])
                @include('partials.field', ['name' => 'room', 'label' => __('Room'), 'placeholder' => '103', 'required' => false])
                @include('partials.field', ['name' => 'homeroom_teacher_id', 'label' => __('Homeroom teacher'), 'options' => $teacherOptions, 'required' => false])

                <div class="modal-action sm:col-span-2">
                    <button type="button" class="btn" onclick="this.closest('dialog').close()">{{ __('Cancel') }}</button>
                    <button class="btn btn-primary">{{ __('Save class') }}</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button>{{ __('Close') }}</button></form>
    </dialog>
@endsection

@push('scripts')
<script>
    // Classes: search, sort, grade chips and "at risk only" filter the cards and the list.
    // The view (Cards / List) and the sort are remembered in the browser.
    (() => {
        const tools = document.getElementById('class-tools');
        if (!tools) return;
        const search = document.getElementById('class-search');
        const sort = document.getElementById('class-sort');
        const risky = document.getElementById('class-risky');
        const panels = document.querySelectorAll('[data-view-panel]');
        const flat = document.querySelector('[data-flat-grid]');
        const tbody = document.querySelector('[data-view-panel="list"] tbody');
        const state = { grade: '', words: '', view: 'cards', sort: 'name', risky: false };
        try {
            if (localStorage.getItem('classes-view') === 'list') state.view = 'list';
            const saved = localStorage.getItem('classes-sort');
            if (['name', 'rate', 'risk'].includes(saved)) state.sort = saved;
        } catch {}
        sort.value = state.sort;
        sort.dispatchEvent(new Event('change'));

        const cards = [...document.querySelectorAll('[data-view-panel="cards"] [data-class-item]')];
        const rows = [...tbody.querySelectorAll('[data-class-item]')];
        const home = new Map(cards.map((card) => [card, card.parentElement])); // the grade grid of each card
        const rate = (el) => (el.dataset.rate === '' ? 1000 : Number(el.dataset.rate)); // no attendance yet: last
        const compare = {
            name: (a, b) => a.dataset.order - b.dataset.order,
            rate: (a, b) => rate(a) - rate(b) || a.dataset.order - b.dataset.order,
            risk: (a, b) => b.dataset.risk - a.dataset.risk || rate(a) - rate(b) || a.dataset.order - b.dataset.order,
        };

        const order = () => {
            const by = compare[state.sort];
            rows.sort(by).forEach((row) => tbody.appendChild(row));
            if (state.sort === 'name') {
                // Back under the grade headings, in name order
                cards.sort(by).forEach((card) => home.get(card).appendChild(card));
                flat.hidden = true;
            } else {
                cards.sort(by).forEach((card) => flat.appendChild(card));
                flat.hidden = false;
            }
        };

        const apply = () => {
            document.querySelectorAll('[data-class-item]').forEach((item) => {
                item.hidden = (state.grade && item.dataset.grade !== state.grade)
                    || (state.words && !item.dataset.search.includes(state.words))
                    || (state.risky && item.dataset.risk === '0');
            });
            // A grade heading disappears when none of its cards is left (or when the cards are sorted in one grid)
            document.querySelectorAll('[data-grade-group]').forEach((group) => {
                group.hidden = state.sort !== 'name' || !group.querySelector('[data-class-item]:not([hidden])');
            });
            panels.forEach((panel) => (panel.hidden = panel.dataset.viewPanel !== state.view));
            const shown = document.querySelector(`[data-view-panel="${state.view}"] [data-class-item]:not([hidden])`);
            document.getElementById('class-empty').hidden = !!shown;
            if (!shown) panels.forEach((panel) => (panel.hidden = true));

            tools.querySelectorAll('[data-grade]').forEach((chip) => {
                const on = chip.dataset.grade === state.grade;
                chip.classList.toggle('btn-primary', on);
                chip.setAttribute('aria-selected', on);
                chip.querySelector('[data-chip-count]').classList.toggle('badge-ghost', !on);
            });
            tools.querySelectorAll('[data-view]').forEach((btn) => {
                const on = btn.dataset.view === state.view;
                btn.classList.toggle('btn-active', on);
                btn.setAttribute('aria-pressed', on);
            });
        };

        tools.addEventListener('click', (e) => {
            const chip = e.target.closest('[data-grade]');
            const view = e.target.closest('[data-view]');
            if (chip) state.grade = chip.dataset.grade;
            if (view) {
                state.view = view.dataset.view;
                try { localStorage.setItem('classes-view', state.view); } catch {}
            }
            if (chip || view) apply();
        });
        search.addEventListener('input', () => {
            state.words = search.value.trim().toLowerCase();
            apply();
        });
        sort.addEventListener('change', () => {
            state.sort = sort.value;
            try { localStorage.setItem('classes-sort', state.sort); } catch {}
            order();
            apply();
        });
        risky.addEventListener('change', () => {
            state.risky = risky.checked;
            apply();
        });

        order();
        apply();
    })();
</script>
@endpush
