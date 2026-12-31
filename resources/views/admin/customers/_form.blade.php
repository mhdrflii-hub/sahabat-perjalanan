@if($errors->any())<div class="form-error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="admin-form">
    <label for="customer-name">Nama *</label><input id="customer-name" name="name" value="{{ old('name', $customer->name) }}" required>
    <label for="customer-whatsapp">Nomor WhatsApp *</label><input id="customer-whatsapp" name="whatsapp" type="tel" inputmode="tel" value="{{ old('whatsapp', $customer->whatsapp) }}" required>
    <label for="customer-email">Email</label><input id="customer-email" type="email" name="email" value="{{ old('email', $customer->email) }}">
    <label for="customer-address">Alamat</label><textarea id="customer-address" name="address" rows="3">{{ old('address', $customer->address) }}</textarea>
    <label for="customer-admin-notes">Catatan admin</label><textarea id="customer-admin-notes" name="admin_notes" rows="3">{{ old('admin_notes', $customer->admin_notes) }}</textarea>
    <h2 class="admin-form-section-title">Akun Sosial Media</h2>
    <label for="customer-instagram">Instagram (opsional)</label><input id="customer-instagram" name="instagram" value="{{ old('instagram', $customer->instagram) }}" maxlength="255" placeholder="Contoh: @namaakun atau tempel tautan profil">
    <label for="customer-tiktok">TikTok (opsional)</label><input id="customer-tiktok" name="tiktok" value="{{ old('tiktok', $customer->tiktok) }}" maxlength="255" placeholder="Contoh: @namaakun atau tempel tautan profil">
    <h2 class="admin-form-section-title">Kontak Darurat *</h2>
    <label for="customer-emergency-name">Nama kontak darurat *</label><input id="customer-emergency-name" name="emergency_contact_name" value="{{ old('emergency_contact_name', $customer->emergency_contact_name) }}" maxlength="255" required placeholder="Nama saudara kandung / keluarga">
    <label for="customer-emergency-relation">Hubungan *</label><select id="customer-emergency-relation" name="emergency_contact_relation" required>
        <option value="">Pilih hubungan</option>
        @foreach(['Saudara kandung', 'Ayah', 'Ibu', 'Suami/Istri', 'Keluarga lainnya'] as $relation)
            <option value="{{ $relation }}" @selected(old('emergency_contact_relation', $customer->emergency_contact_relation ?? null) === $relation)>{{ $relation }}</option>
        @endforeach
    </select>
    <label for="customer-emergency-phone">Nomor WhatsApp/HP kontak darurat *</label><input id="customer-emergency-phone" name="emergency_contact_phone" type="tel" inputmode="tel" value="{{ old('emergency_contact_phone', $customer->emergency_contact_phone) }}" maxlength="25" required placeholder="Contoh: 0812 3456 7890">
    @if(! $customer->exists)
        <h2 class="admin-form-section-title">Dokumen Pelanggan (KTP, SIM, KK)</h2>
        <p class="admin-form-help">Upload foto KTP, SIM, dan KK di sini, masing-masing opsional. Dokumen disimpan privat dan hanya dapat dibuka admin yang login. Format JPG, PNG, WebP, atau PDF, maksimal 10 MB per file.</p>
        <label for="customer-document-ktp">Foto KTP (opsional)</label><input id="customer-document-ktp" type="file" name="documents[KTP]" accept="image/jpeg,image/png,image/webp,application/pdf">
        <label for="customer-document-sim">Foto SIM (opsional)</label><input id="customer-document-sim" type="file" name="documents[SIM]" accept="image/jpeg,image/png,image/webp,application/pdf">
        <label for="customer-document-kk">Foto KK (opsional)</label><input id="customer-document-kk" type="file" name="documents[KK]" accept="image/jpeg,image/png,image/webp,application/pdf">
    @else
        <h2 class="admin-form-section-title">Dokumen Pelanggan (KTP, SIM, KK)</h2>
        <p class="admin-form-help">Upload, ganti, atau hapus Foto KTP, Foto SIM, dan Foto KK ada di bagian <a href="#dokumen">Dokumen Pelanggan</a> di bawah form ini.</p>
    @endif
    <div class="form-actions"><button class="button button-gold" type="submit">Simpan</button></div>
</div>
