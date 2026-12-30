@if($errors->any())<div class="form-error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="admin-form">
    <label for="customer-name">Nama *</label><input id="customer-name" name="name" value="{{ old('name', $customer->name) }}" required>
    <label for="customer-whatsapp">Nomor WhatsApp *</label><input id="customer-whatsapp" name="whatsapp" value="{{ old('whatsapp', $customer->whatsapp) }}" required>
    <label for="customer-email">Email</label><input id="customer-email" type="email" name="email" value="{{ old('email', $customer->email) }}">
    <label for="customer-address">Alamat</label><textarea id="customer-address" name="address" rows="3">{{ old('address', $customer->address) }}</textarea>
    <label for="customer-admin-notes">Catatan admin</label><textarea id="customer-admin-notes" name="admin_notes" rows="3">{{ old('admin_notes', $customer->admin_notes) }}</textarea>
    <div class="form-actions"><button class="button button-gold" type="submit">Simpan</button></div>
</div>
