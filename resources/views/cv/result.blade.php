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
        <div class="mb-4">
            <div class="relative">
                <input type="text" 
                       id="searchInput" 
                       placeholder="Search by Source File or Generated file name..." 
                       class="w-full px-4 py-2 pl-10 rounded-lg border border-slate-200 focus:border-slate-400 focus:outline-none focus:ring-0 text-sm">
                <svg class="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-slate-400" viewBox="0 0 24 24" fill="none">
                    <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>
        </div>
        <div class="overflow-hidden rounded-xl border">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                <tr>
                    <th class="px-4 py-2 text-left font-medium">Source File</th>
                    <th class="px-4 py-2 text-left font-medium">Generated</th>
                    <th class="px-4 py-2 text-left font-medium">Actions</th>
                </tr>
                </thead>
                <tbody id="resultsTableBody" class="divide-y divide-slate-100">
                @foreach($processed as $index => $row)
                    <tr class="searchable-row" data-source="{{ strtolower($row['source']) }}" data-generated="{{ strtolower($row['result']) }}">
                        <td class="px-4 py-2">{{ $row['source'] }}</td>
                        <td class="px-4 py-2">
                            <span class="inline-flex items-center gap-2">
                                <span>{{ $row['result'] }}</span>
                                <button type="button"
                                        class="text-xs text-slate-500 hover:text-slate-800 underline"
                                        data-role="copy-path"
                                        data-file="{{ $row['result'] }}">
                                    Copy name
                                </button>
                            </span>
                        </td>
                        <td class="px-4 py-2">
                            <div class="flex items-center gap-2">
                                <button type="button"
                                        class="px-3 py-1 rounded-lg border border-slate-200 hover:border-slate-300 hover:bg-slate-50 transition text-xs font-medium"
                                        data-action="edit"
                                        data-index="{{ $index }}"
                                        data-id="{{ $row['id'] ?? '' }}">
                                    Edit
                                </button>
                                <button type="button"
                                        class="px-3 py-1 rounded-lg border border-slate-200 hover:border-slate-300 hover:bg-slate-50 transition text-xs font-medium"
                                        data-action="view"
                                        data-index="{{ $index }}"
                                        data-id="{{ $row['id'] ?? '' }}">
                                    View
                                </button>
                            </div>
                        </td>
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

    <div id="edit-modal"
         class="fixed inset-0 z-40 hidden items-center justify-center bg-black/40 px-4">
        <div class="w-full max-w-xl rounded-xl bg-white shadow-xl">
            <div class="flex items-center justify-between border-b px-6 py-4">
                <h3 class="text-base font-semibold">Edit Contact Details</h3>
                <button type="button" class="text-slate-400 hover:text-slate-600" data-close-modal="edit">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none">
                        <path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="1.5"
                              stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
            </div>
            <form id="edit-form" class="px-6 py-4 space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-slate-500 uppercase tracking-wide mb-1">
                        Name
                    </label>
                    <input type="text" name="full_name"
                           class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-slate-400 focus:outline-none focus:ring-0">
                </div>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-500 uppercase tracking-wide mb-1">
                            Email
                        </label>
                        <input type="email" name="email"
                               class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-slate-400 focus:outline-none focus:ring-0">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500 uppercase tracking-wide mb-1">
                            Phone
                        </label>
                        <input type="text" name="phone"
                               class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-slate-400 focus:outline-none focus:ring-0">
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-500 uppercase tracking-wide mb-1">
                            Nationality
                        </label>
                        <input type="text" name="nationality"
                               class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-slate-400 focus:outline-none focus:ring-0">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500 uppercase tracking-wide mb-1">
                            Visa
                        </label>
                        <input type="text" name="visa"
                               class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-slate-400 focus:outline-none focus:ring-0">
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-500 uppercase tracking-wide mb-1">
                            LinkedIn
                        </label>
                        <input type="text" name="linkedin"
                               class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-slate-400 focus:outline-none focus:ring-0">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500 uppercase tracking-wide mb-1">
                            Address
                        </label>
                        <input type="text" name="address"
                               class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-slate-400 focus:outline-none focus:ring-0">
                    </div>
                </div>
                <div class="flex items-center justify-end gap-3 border-t pt-4">
                    <button type="button"
                            class="rounded-lg px-4 py-2 text-sm font-medium text-slate-500 hover:text-slate-700"
                            data-close-modal="edit">
                        Cancel
                    </button>
                    <button type="submit"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="preview-modal"
         class="fixed inset-0 z-30 hidden items-center justify-center bg-black/40 px-4">
        <div class="flex h-[85vh] w-full max-w-4xl flex-col overflow-hidden rounded-xl bg-white shadow-xl">
            <div class="flex items-center justify-between border-b px-6 py-4">
                <h3 class="text-base font-semibold">Preview</h3>
                <button type="button" class="text-slate-400 hover:text-slate-600" data-close-modal="preview">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none">
                        <path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="1.5"
                              stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
            </div>
            <div id="preview-body" class="flex-1 overflow-auto px-6 py-4 text-sm text-slate-700">
                <div class="text-center text-slate-400">Loading preview...</div>
            </div>
        </div>
    </div>

    <template id="toast-template">
        <div class="pointer-events-auto flex items-center gap-3 rounded-lg bg-slate-900 px-4 py-3 text-sm text-white shadow-lg">
            <span data-toast-message></span>
            <button type="button" class="text-slate-300 hover:text-white" data-toast-close>&times;</button>
        </div>
    </template>

    <div id="toast-container" class="fixed bottom-6 right-6 z-50 flex flex-col items-end gap-3"></div>

    <script>
        window.CV_RESULTS = {
            target: @json($target),
            bundle: @json($bundle),
            rows: @json($processed),
        };
    </script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const state = {
                currentIndex: null,
                saving: false,
            };

            const editModal = document.getElementById('edit-modal');
            const previewModal = document.getElementById('preview-modal');
            const previewBody = document.getElementById('preview-body');
            const editForm = document.getElementById('edit-form');
            const toastTemplate = document.getElementById('toast-template');
            const toastContainer = document.getElementById('toast-container');

            const showModal = (modal) => {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            };
            const hideModal = (modal) => {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            };
            const showToast = (message) => {
                if (!toastTemplate) return;
                const clone = toastTemplate.content.cloneNode(true);
                const el = clone.querySelector('[data-toast-message]');
                if (el) el.textContent = message;
                const wrapper = clone.querySelector('[data-toast-close]')?.closest('div');
                toastContainer.appendChild(clone);
                const toast = toastContainer.lastElementChild;
                const closeBtn = toast.querySelector('[data-toast-close]');
                const remove = () => {
                    toast?.classList.add('opacity-0', 'translate-y-2');
                    setTimeout(() => toast?.remove(), 200);
                };
                closeBtn?.addEventListener('click', remove);
                setTimeout(remove, 4000);
            };

            document.querySelectorAll('[data-close-modal]').forEach(btn => {
                const target = btn.getAttribute('data-close-modal');
                const modal = target === 'edit' ? editModal : previewModal;
                btn.addEventListener('click', () => hideModal(modal));
            });

            document.addEventListener('click', (event) => {
                if (event.target.hasAttribute('data-action')) {
                    const action = event.target.getAttribute('data-action');
                    const index = parseInt(event.target.getAttribute('data-index'), 10);
                    if (Number.isInteger(index)) {
                        const row = window.CV_RESULTS.rows[index];
                        if (!row) return;
                        if (action === 'edit') {
                            state.currentIndex = index;
                            populateEditForm(row);
                            showModal(editModal);
                        } else if (action === 'view') {
                            showPreview(row);
                        }
                    }
                }

                if (event.target.hasAttribute('data-role') && event.target.getAttribute('data-role') === 'copy-path') {
                    const file = event.target.getAttribute('data-file');
                    navigator.clipboard?.writeText(file).then(() => {
                        showToast('File name copied to clipboard');
                    }).catch(() => {
                        showToast('Unable to copy file name');
                    });
                }
            });

            const populateEditForm = (row) => {
                const data = row.data ?? {};
                editForm.full_name.value = data.full_name ?? '';
                editForm.email.value = data.email ?? '';
                editForm.phone.value = data.phone ?? '';
                editForm.nationality.value = data.nationality ?? '';
                editForm.visa.value = data.visa ?? '';
                editForm.linkedin.value = data.linkedin ?? '';
                editForm.address.value = data.address ?? '';
            };

            editForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                if (state.currentIndex === null || state.saving) return;
                state.saving = true;
                const row = window.CV_RESULTS.rows[state.currentIndex];
                if (!row?.id) {
                    showToast('Document metadata missing. Please regenerate this CV.');
                    state.saving = false;
                    return;
                }
                const formData = new FormData(editForm);
                const payload = {
                    id: row.id,
                    bundle: window.CV_RESULTS.bundle,
                    data: {
                        ...row.data,
                        full_name: formData.get('full_name') ?? '',
                        email: formData.get('email') ?? '',
                        phone: formData.get('phone') ?? '',
                        nationality: formData.get('nationality') ?? '',
                        visa: formData.get('visa') ?? '',
                        linkedin: formData.get('linkedin') ?? '',
                        address: formData.get('address') ?? '',
                    },
                };

                try {
                    const response = await fetch('{{ route('cv.update') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                        },
                        body: JSON.stringify(payload),
                    });

                    if (!response.ok) {
                        const error = await response.json().catch(() => ({}));
                        throw new Error(error.message ?? 'Unable to save changes.');
                    }

                    const result = await response.json();
                    row.data = result.data;
                    if (result.result) {
                        row.result = result.result;
                        const rowEl = document.querySelector(`[data-action="edit"][data-index="${state.currentIndex}"]`)?.closest('tr');
                        const nameCell = rowEl?.querySelector('[data-role="copy-path"]');
                        const nameSpan = rowEl?.querySelector('td:nth-child(2) span:first-child');
                        if (nameSpan) nameSpan.textContent = result.result;
                        if (nameCell) nameCell.setAttribute('data-file', result.result);
                    }

                    hideModal(editModal);
                    showToast('Document updated successfully');
                } catch (error) {
                    console.error(error);
                    showToast(error.message ?? 'Failed to save changes');
                } finally {
                    state.saving = false;
                }
            });

            const showPreview = async (row) => {
                if (!row?.id) {
                    previewBody.innerHTML = '<div class="text-center text-rose-500">Preview unavailable for this document. Please regenerate it.</div>';
                    showModal(previewModal);
                    return;
                }
                previewBody.innerHTML = '<div class="text-center text-slate-400">Loading preview...</div>';
                showModal(previewModal);
                try {
                    const params = new URLSearchParams({
                        id: row.id,
                        target: window.CV_RESULTS.target,
                        file: row.result,
                    });
                    const response = await fetch('{{ route('cv.preview') }}?' + params.toString(), {
                        headers: { 'Accept': 'application/json' },
                    });
                    if (!response.ok) {
                        const error = await response.json().catch(() => ({}));
                        throw new Error(error.message ?? 'Unable to load preview.');
                    }
                    const data = await response.json();
                    previewBody.innerHTML = data.html ?? '<div class="text-center text-slate-400">No preview available.</div>';
                } catch (error) {
                    console.error(error);
                    previewBody.innerHTML = '<div class="text-center text-rose-500">' + (error.message ?? 'Failed to load preview') + '</div>';
                }
            };

            // Live search functionality
            const searchInput = document.getElementById('searchInput');
            const tableRows = document.querySelectorAll('.searchable-row');
            
            if (searchInput) {
                searchInput.addEventListener('input', (e) => {
                    const searchTerm = e.target.value.toLowerCase().trim();
                    
                    tableRows.forEach(row => {
                        const source = row.getAttribute('data-source') || '';
                        const generated = row.getAttribute('data-generated') || '';
                        
                        if (searchTerm === '' || 
                            source.includes(searchTerm) || 
                            generated.includes(searchTerm)) {
                            row.style.display = '';
                        } else {
                            row.style.display = 'none';
                        }
                    });
                });
            }
        });
    </script>
@endsection
