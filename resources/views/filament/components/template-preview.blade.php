@if ($template?->file)
    <img
        src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($template->file) }}"
        alt="{{ $template->name }}"
        class="rounded-lg border border-gray-200 dark:border-gray-700"
        style="max-height: 260px; width: auto;"
    />
@endif
