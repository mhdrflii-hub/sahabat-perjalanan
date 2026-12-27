@if($errors->any())<div><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div style="display:grid;gap:1rem;max-width:640px">
<label>Nama *<input name="name" value="{{ old('name', $customer->name) }}" required style="display:block;width:100%;padding:.6rem"></label>
<label>Nomor WhatsApp *<input name="whatsapp" value="{{ old('whatsapp', $customer->whatsapp) }}" required style="display:block;width:100%;padding:.6rem"></label>
<label>Email<input type="email" name="email" value="{{ old('email', $customer->email) }}" style="display:block;width:100%;padding:.6rem"></label>
<label>Alamat<textarea name="address" rows="3" style="display:block;width:100%;padding:.6rem">{{ old('address', $customer->address) }}</textarea></label>
<label>Catatan admin<textarea name="admin_notes" rows="3" style="display:block;width:100%;padding:.6rem">{{ old('admin_notes', $customer->admin_notes) }}</textarea></label>
<button type="submit">Simpan</button>
</div>
