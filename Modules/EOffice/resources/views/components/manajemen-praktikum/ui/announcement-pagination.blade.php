@props(['paginator'])
{{-- Keep the existing desktop paginator; use the shared single-row pattern on mobile. --}}
<div class="mp-pagination-desktop-view">{{ $paginator->links() }}</div>
<div class="mp-pagination-mobile-view">
    <x-eoffice::manajemen-praktikum.ui.pagination :paginator="$paginator" :options="[$paginator->perPage()]" />
</div>
