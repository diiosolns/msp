{{-- Phase 9F: Access & Roles sections. --}}
<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><a class="nav-link @if(request()->routeIs('platform.access.index')) active @endif" href="{{ route('platform.access.index') }}">Institutions &amp; users</a></li>
  <li class="nav-item"><a class="nav-link @if(request()->routeIs('platform.access.catalogue')) active @endif" href="{{ route('platform.access.catalogue') }}">Roles &amp; permissions</a></li>
  @can('platform.users.view')<li class="nav-item"><a class="nav-link" href="{{ route('platform.users.index') }}">Platform staff</a></li>@endcan
</ul>
