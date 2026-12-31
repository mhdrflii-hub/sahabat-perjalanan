@extends('layouts.admin')

@section('title', 'Aktivitas Admin')

@section('content')
    <div class="admin-content"><p class="eyebrow">AUDIT TRAIL</p><h1>Aktivitas admin</h1>
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Waktu</th><th>Admin</th><th>Peristiwa</th><th>Deskripsi</th><th>Rincian</th><th>IP</th></tr></thead><tbody>
            @forelse ($logs as $log)
                <tr>
                    <td data-label="Waktu">{{ $log->created_at->format('d/m/Y H:i') }}</td>
                    <td data-label="Admin">{{ $log->user?->name ?? 'Sistem/Pelanggan' }}</td>
                    <td data-label="Peristiwa">{{ $log->event }}</td>
                    <td data-label="Deskripsi">{{ $log->description }}</td>
                    <td data-label="Rincian">
                        @php
                            $properties = is_array($log->properties) ? $log->properties : [];
                            $before = $properties['before'] ?? null;
                            $after = $properties['after'] ?? null;

                            if (! is_array($before) && array_key_exists('from', $properties)) {
                                $before = ['status' => $properties['from']];
                            }

                            if (! is_array($after) && array_key_exists('to', $properties)) {
                                $after = ['status' => $properties['to']];
                            }

                            $hasSnapshots = is_array($before) || is_array($after);
                            $isCreateEvent = str_ends_with($log->event, '.created')
                                || str_ends_with($log->event, '_created');
                            $isDeleteEvent = str_ends_with($log->event, '.deleted')
                                || str_ends_with($log->event, '_deleted');
                            $jsonOptions = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
                        @endphp
                        @if ($properties !== [])
                            <details class="activity-log-details">
                                <summary>Rincian perubahan</summary>
                                @if ($hasSnapshots)
                                    <div class="activity-log-detail-grid">
                                        <div>
                                            <strong>Sebelum</strong>
                                            @if (is_array($before))
                                                <pre>{{ json_encode($before, $jsonOptions) }}</pre>
                                            @else
                                                <p>{{ $isCreateEvent ? 'Belum ada data sebelumnya.' : 'Snapshot sebelum tidak tersedia.' }}</p>
                                            @endif
                                        </div>
                                        <div>
                                            <strong>Sesudah</strong>
                                            @if (is_array($after) && $after === [] && $isDeleteEvent)
                                                <p>Data telah dihapus.</p>
                                            @elseif (is_array($after))
                                                <pre>{{ json_encode($after, $jsonOptions) }}</pre>
                                            @else
                                                <p>Snapshot sesudah tidak tersedia.</p>
                                            @endif
                                        </div>
                                    </div>
                                @else
                                    <pre class="activity-log-properties">{{ json_encode($properties, $jsonOptions) }}</pre>
                                @endif
                            </details>
                        @else
                            -
                        @endif
                    </td>
                    <td data-label="IP">{{ $log->ip_address ?: '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="6">Belum ada aktivitas tercatat.</td></tr>
            @endforelse
        </tbody></table></div>
        {{ $logs->links() }}
    </div>
@endsection
