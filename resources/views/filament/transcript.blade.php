@php
    use Modules\AiChat\Ai\Tools\GenerateImage;
@endphp

@if ($messages->isEmpty())
    <x-filament::empty-state
        :contained="false"
        icon="heroicon-o-chat-bubble-left-right"
        :heading="__('No saved messages')"
        :description="__('A reply that fails isn\'t saved, and neither is its question.')"
    />
@else
    <div class="flex flex-col gap-6">
        @foreach ($messages as $message)
            @php
                $isUser = $message->role === 'user';
                $images = collect($message->tool_results)
                    ->filter(fn (array $result): bool => $result['name'] === GenerateImage::NAME && empty($result['failed']))
                    ->map(fn (array $result): mixed => is_string($result['result']) ? json_decode($result['result'], true) : $result['result'])
                    ->filter(fn (mixed $image): bool => is_array($image) && filled($image['url'] ?? null));
            @endphp

            <div data-role="{{ $message->role }}" @class(['flex flex-col gap-1.5', 'items-end' => $isUser, 'items-start' => ! $isUser])>
                <div class="flex items-baseline gap-2 px-1 text-xs text-gray-500 dark:text-gray-400">
                    <span class="font-medium text-gray-700 dark:text-gray-200">{{ $isUser ? $name : __('Assistant') }}</span>
                    <time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->isoFormat('lll') }}</time>
                </div>

                @foreach ($images as $image)
                    <img src="{{ $image['url'] }}" alt="{{ $image['prompt'] ?? '' }}" loading="lazy" class="w-full max-w-sm rounded-2xl" />
                @endforeach

                @if (filled($message->content))
                    @if ($isUser)
                        <div class="max-w-[85%] rounded-2xl rounded-tr-sm bg-gray-900 px-4 py-2.5 text-sm break-words whitespace-pre-wrap text-white dark:bg-gray-200 dark:text-gray-950">{{ $message->content }}</div>
                    @else
                        <div class="fi-prose max-w-[85%] overflow-x-auto rounded-2xl rounded-tl-sm bg-gray-100 px-4 py-2.5 text-sm break-words dark:bg-white/5">
                            {!! str($message->content)->markdown()->sanitizeHtml() !!}
                        </div>
                    @endif
                @endif
            </div>
        @endforeach
    </div>
@endif
