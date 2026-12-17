@props([
    'title',
    'description',
])

<div class="flex w-full flex-col gap-2 text-center">
    <h1 class="font-card text-2xl font-bold text-ivory">{{ $title }}</h1>
    <p class="text-sm leading-relaxed text-soft">{{ $description }}</p>
</div>
