{{-- Pemberitahuan bahwa data angkatan ini sudah diarsipkan dan hanya bisa dibaca. --}}
@props(['batch' => null])

@if ($batch?->isArchived())
    <flux:callout icon="archive-box" data-test="archive-notice" :attributes="$attributes"
                  :text="__(':name sudah diarsipkan (:from – :to). Datanya bisa dibuka dan diunduh, tetapi tidak bisa diubah.', ['name' => $batch->name, 'from' => tanggal($batch->start_date), 'to' => tanggal($batch->end_date)])" />
@endif
