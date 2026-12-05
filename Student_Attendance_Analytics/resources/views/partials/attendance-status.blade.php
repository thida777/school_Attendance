{{-- One attendance status as a small badge: Present / Absent / Permission (ច្បាប់) --}}
@switch($status)
    @case('present')<span class="badge badge-soft badge-success">{{ __('Present') }}</span>@break
    @case('permission')<span class="badge badge-soft badge-warning"><i data-lucide="file-text" class="size-3"></i>{{ __('Permission') }}</span>@break
    @default<span class="badge badge-soft badge-error">{{ __('Absent') }}</span>
@endswitch
