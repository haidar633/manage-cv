@extends('layouts.app')

@section('content')
    <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <section class="bg-white rounded-2xl shadow p-8">
            <div class="flex items-start justify-between gap-6 flex-col lg:flex-row">
                <div>
                    <h2 class="text-2xl font-semibold text-slate-900">Turn messy CVs into polished templates</h2>
                    <p class="mt-2 text-slate-500 leading-relaxed">
                        Upload a PDF or Word document and let the extractor rebuild it using the
                        `Cv.docx` template. You can review and fine-tune every field before exporting.
                    </p>
                </div>
            </div>

            <form method="POST" action="{{ route('cv.import') }}" enctype="multipart/form-data" class="mt-8 space-y-6">
                @csrf
                <div>
                    <label for="files" class="block text-sm font-medium text-slate-700">
                        Source CV files
                    </label>

                    <div class="mt-2">
                        <label for="files" class="flex flex-col items-center justify-center gap-3 border-2 border-dashed border-slate-300 hover:border-slate-400 rounded-xl px-6 py-10 cursor-pointer transition bg-slate-50">
                            <div class="flex flex-col items-center gap-3 text-slate-600">
                                <svg class="h-8 w-8 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path d="M12 16V4M12 16l-3-3M12 16l3-3" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M6 19h12a2 2 0 0 0 2-2v-5.5a2 2 0 0 0-2-2h-1.5" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                                <div class="text-center">
                                    <p class="text-base font-medium text-slate-700">Drop PDFs or DOCX files here</p>
                                    <p class="text-sm text-slate-500">or click to browse — up to 8 MB each</p>
                                </div>
                            </div>
                            <p id="fileLabel" class="text-xs text-slate-400 uppercase tracking-wide">No files selected</p>
                        </label>
                        <input id="files" name="files[]" type="file" accept=".pdf,.docx" class="sr-only" multiple required>
                    </div>
                    @error('files')
                        <p class="mt-2 text-sm text-rose-600">{{ $message }}</p>
                    @enderror
                    @error('files.*')
                        <p class="mt-2 text-sm text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center justify-between gap-4">
                    <div class="text-sm text-slate-500">
                        <p class="font-medium text-slate-600">How it works</p>
                        <ol class="mt-2 space-y-1">
                            <li>1. Upload one or many CVs in PDF or DOCX format.</li>
                            <li>2. We parse each file and map it onto the template sections.</li>
                            <li>3. Download the generated DOCX files styled like `template CV.docx`.</li>
                        </ol>
                    </div>
                    <button type="submit" class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-slate-900 text-white hover:bg-slate-800 transition">
                        <span>Generate DOCX</span>
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none">
                            <path d="M5 12h14M13 6l6 6-6 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                </div>
            </form>
        </section>

        <aside class="space-y-6">
            <div class="bg-white rounded-2xl shadow p-6">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Template summary</h3>
                <p class="mt-3 text-sm text-slate-600 leading-relaxed">
                    The exported document uses the same layout and styling as the reference `Cv.docx`.
                    Experience and education entries become bullet blocks, while skills and languages are rendered inline.
                </p>
                <ul class="mt-4 space-y-2 text-sm text-slate-600">
                    <li>• Preserve typography and spacing from the template</li>
                    <li>• Clone rows automatically for multi-line sections</li>
                    <li>• Supports DOCX or PDF output</li>
                </ul>
            </div>

            <div id="batch-help" class="bg-slate-900 text-white rounded-2xl shadow p-6">
                <h3 class="text-sm font-semibold uppercase tracking-wide">Need batch mode?</h3>
                <p class="mt-3 text-sm text-slate-100 leading-relaxed">
                    Coming soon: drop a whole folder of CVs and get a ready-to-download bundle
                    formatted to the same template. The existing batch endpoint is still available if you already use it.
                </p>
            </div>
        </aside>
    </div>

    <script>
        const fileInput = document.getElementById('files');
        const fileLabel = document.getElementById('fileLabel');
        if (fileInput && fileLabel) {
            fileInput.addEventListener('change', () => {
                const files = Array.from(fileInput.files || []);
                if (!files.length) {
                    fileLabel.textContent = 'No files selected';
                    return;
                }
                const names = files.slice(0, 3).map(f => f.name).join(', ');
                const extra = files.length > 3 ? ` +${files.length - 3} more` : '';
                fileLabel.textContent = `${names}${extra}`;
            });
        }
    </script>
@endsection
