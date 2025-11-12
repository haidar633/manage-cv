@extends('layouts.app')

@section('content')
    <div class="bg-white rounded-2xl shadow p-6">
        <h2 class="text-lg font-semibold mb-4">Results</h2>

        @if($bundle)
            <div class="mb-4">
                <a href="{{ route('cv.download', $bundle) }}"
                   class="inline-block px-4 py-2 rounded-lg bg-slate-900 text-white hover:bg-slate-800">
                    Download all DOCX (ZIP)
                </a>
                <span class="ml-3 text-sm text-slate-500">Saved under <code>storage/app/{{ $target }}</code></span>
            </div>
        @endif

        <a href="{{ route('cv.form') }}" class="inline-flex items-center text-sm text-slate-500 hover:text-slate-800 mb-6 gap-1">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none">
                <path d="M10 19l-7-7 7-7M3 12h18" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Start another batch
        </a>

        @if(!empty($processed))
        <div class="overflow-hidden rounded-xl border">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                <tr>
                    <th class="px-4 py-2 text-left font-medium">Source File</th>
                    <th class="px-4 py-2 text-left font-medium">Generated</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($processed as $row)
                    <tr>
                        <td class="px-4 py-2">{{ $row['source'] }}</td>
                        <td class="px-4 py-2">{{ $row['result'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @else
            <p class="text-sm text-slate-500">No files were converted. Please try again with different documents.</p>
        @endif

        @if(!empty($skipped))
            <div class="mt-6">
                <h3 class="text-sm font-medium text-slate-600 uppercase tracking-wide">Skipped files</h3>
                <ul class="mt-2 text-sm text-slate-500 space-y-1 list-disc list-inside">
                    @foreach($skipped as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endsection
