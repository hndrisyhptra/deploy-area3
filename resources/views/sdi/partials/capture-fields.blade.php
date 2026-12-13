@php
    $savedUimUrl = $savedUimUrl ?? null;
    $limit = \App\Services\EvidenceUploadLimits::effectiveFileMiB();
@endphp

@foreach(['uim' => [$uimField, '1. Upload Capture UIM'], 'ihld' => ['capture_ihld', '2. Upload Capture IHLD']] as $capture => [$field, $label])
    @php($saved = $capture === 'uim' && $savedUimUrl)
    <div>
        <label for="{{ $inputPrefix }}-{{ $capture }}" class="block text-sm font-bold text-gray-700 dark:text-gray-300">{{ $label }}</label>
        @if($capture === 'uim')
            <a data-saved-uim href="{{ $savedUimUrl }}" @if(!$saved) hidden @endif target="_blank" rel="noopener"
               class="mt-2 text-xs font-bold text-blue-700 hover:underline dark:text-blue-300">Lihat Capture UIM tersimpan ↗</a>
        @endif
        <div data-capture-panel="{{ $capture }}" @if($saved) hidden @endif>
            <input type="file" id="{{ $inputPrefix }}-{{ $capture }}" name="{{ $field }}" data-capture="{{ $capture }}"
                   accept="image/jpeg,image/png,image/webp" @disabled($saved) @required(!$saved)
                   aria-describedby="{{ $inputPrefix }}-{{ $capture }}-hint"
                   class="mt-2 block w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-700 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:font-bold file:text-blue-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:file:bg-gray-700 dark:file:text-white">
            <p id="{{ $inputPrefix }}-{{ $capture }}-hint" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                Wajib · JPG, PNG, atau WEBP · Maksimal {{ $limit }} MB per file
            </p>
        </div>
    </div>
@endforeach
