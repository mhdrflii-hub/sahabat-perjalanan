<h2 class="admin-section-title" id="dokumen">Dokumen Pelanggan (KTP, SIM, KK)</h2>
<p>Dokumen disimpan privat dan hanya dapat dibuka admin yang login. Upload KTP, SIM, dan KK masing-masing di slotnya; upload baru menggantikan file lama pada slot yang sama.</p>
@php
    $documentSlots = ['KTP' => 'Foto KTP', 'SIM' => 'Foto SIM', 'KK' => 'Foto KK'];
    $slotDocuments = [];
    foreach (array_keys($documentSlots) as $slotType) {
        $slotDocuments[$slotType] = $customer->documents->firstWhere('document_type', $slotType);
    }
    $slotDocumentIds = collect($slotDocuments)->filter()->pluck('id')->all();
    $otherDocuments = $customer->documents->reject(fn ($document) => in_array($document->id, $slotDocumentIds, true));
@endphp
<div class="admin-document-slots">
    @foreach($documentSlots as $slotType => $slotLabel)
        @php $slotDocument = $slotDocuments[$slotType]; @endphp
        <section class="admin-document-slot" aria-label="{{ $slotLabel }}">
            <h3>{{ $slotLabel }}</h3>
            @if($slotDocument)
                <p class="admin-document-status is-uploaded">Sudah diunggah · {{ $slotDocument->created_at->format('d/m/Y H:i') }}</p>
                <a class="admin-document-file" href="{{ route('admin.customers.documents.show', [$customer, $slotDocument]) }}" target="_blank" rel="noopener">{{ $slotDocument->original_name }}</a>
            @else
                <p class="admin-document-status">Belum diunggah</p>
            @endif
            <form method="POST" action="{{ route('admin.customers.documents.store', $customer) }}" enctype="multipart/form-data" @if($slotDocument) onsubmit="return confirm(@js('Ganti ' . $slotLabel . ' milik ' . $customer->name . '? File lama akan dihapus permanen.'))" @endif>
                @csrf
                <input type="hidden" name="document_type" value="{{ $slotType }}">
                <input type="file" name="document" accept="image/jpeg,image/png,image/webp,application/pdf" required aria-label="File {{ $slotLabel }}">
                <button class="button button-dark" type="submit">{{ $slotDocument ? 'Ganti '.$slotLabel : 'Upload '.$slotLabel }}</button>
            </form>
            @if($slotDocument)
                <div class="admin-row-actions">
                    <form method="POST" action="{{ route('admin.customers.documents.destroy', [$customer, $slotDocument]) }}" onsubmit="return confirm(@js('Hapus ' . $slotLabel . ' milik ' . $customer->name . '?'))">@csrf @method('DELETE')<button type="submit">Hapus {{ $slotType }}</button></form>
                </div>
            @endif
        </section>
    @endforeach
</div>
@if($otherDocuments->isNotEmpty())
    <h3>Dokumen Lainnya</h3>
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead><tr><th>Jenis</th><th>File</th><th>Diunggah</th><th>Tindakan</th></tr></thead>
            <tbody>
            @foreach($otherDocuments as $document)
                <tr>
                    <td data-label="Jenis">{{ $document->document_type }}</td>
                    <td data-label="File"><a href="{{ route('admin.customers.documents.show', [$customer, $document]) }}" target="_blank" rel="noopener">{{ $document->original_name }}</a></td>
                    <td data-label="Diunggah">{{ $document->created_at->format('d/m/Y H:i') }}</td>
                    <td data-label="Tindakan"><div class="admin-row-actions"><form method="POST" action="{{ route('admin.customers.documents.destroy', [$customer, $document]) }}" onsubmit="return confirm(@js('Hapus dokumen ' . $document->document_type . ' milik ' . $customer->name . '?'))">@csrf @method('DELETE')<button type="submit">Hapus</button></form></div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
