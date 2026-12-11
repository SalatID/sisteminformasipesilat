@php
    $user = auth()->user();
    $displayName = $user->fullname ?: $user->email;
    $roleText = \App\Models\User::mapRoleToText($user->role);

    $words = preg_split('/\s+/', trim((string) $displayName)) ?: [];
    $initials = strtoupper(mb_substr($words[0] ?? '', 0, 1) . mb_substr($words[1] ?? '', 0, 1));

    // Route aktif: cocokkan nama route persis, dan seluruh turunannya untuk route *.index
    $routeActive = function ($src) {
        if (!$src || $src === '#') {
            return false;
        }
        $wildcard = preg_replace('/\.index$/', '.*', $src);

        return request()->routeIs($src) || ($wildcard !== $src && request()->routeIs($wildcard));
    };
    $menuItems = \App\Http\Controllers\Controller::list_menu();
@endphp
<div class="sidebar">
    <!-- Sidebar user panel -->
    <div class="user-panel mt-3 pb-3 mb-3 d-flex">
      <div class="image">
        <span class="sip-avatar" aria-hidden="true">{{ $initials !== '' ? $initials : '?' }}</span>
      </div>
      <div class="info">
        <span class="d-block sip-user-name" title="{{ $displayName }}">{{ $displayName }}</span>
        @if ($roleText && $roleText !== $displayName)
          <small class="text-white sip-user-role" title="{{ $roleText }}">{{ $roleText }}</small>
        @elseif ($user->email && $user->email !== $displayName)
          <small class="text-white sip-user-role" title="{{ $user->email }}">{{ $user->email }}</small>
        @endif
      </div>
    </div>

    <!-- SidebarSearch Form -->
    <div class="form-inline">
      <label class="sr-only" for="sidebar-menu-search">Cari menu</label>
      <div class="input-group" data-widget="sidebar-search">
        <input id="sidebar-menu-search" class="form-control form-control-sidebar" type="search"
          placeholder="Cari menu…" aria-label="Cari menu">
        <div class="input-group-append">
          <span class="btn btn-sidebar" aria-hidden="true"><i class="fas fa-search fa-fw" aria-hidden="true"></i></span>
        </div>
      </div>
    </div>

    <!-- Sidebar Menu -->
    <nav class="mt-2" aria-label="Menu utama">
      <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" data-accordion="false">
             <li class="nav-item">
              <a href="{{route('dashboard')}}" class="nav-link {{ $routeActive('dashboard') ? 'active' : '' }}"
                aria-label="Dashboard"
                @if ($routeActive('dashboard')) aria-current="page" @endif>
                <i class="nav-icon fas fa-tachometer-alt" aria-hidden="true"></i>
                <p>Dashboard</p>
              </a>
            </li>
             @foreach ($menuItems as $item)
              @canany($item["permision"])
              @php
                $selfActive = $routeActive($item['src'] ?? null);
                $childActive = collect($item['children'] ?? [])->contains(fn ($child) => $routeActive($child['src'] ?? null));
                $isOpen = $childActive;
                $hasChildren = count($item["children"]) > 0;
              @endphp
              <li class="nav-item {{ $isOpen ? 'menu-open' : '' }}">
                <a href="{{$item['src']!='#'?route($item['src']):'#'}}" class="nav-link {{ ($isOpen || $selfActive) ? 'active' : '' }}"
                  aria-label="{{ $item['name'] }}"
                  @if ($hasChildren) aria-expanded="{{ $isOpen ? 'true' : 'false' }}" @endif
                  @if ($selfActive) aria-current="page" @endif>
                  <i class="nav-icon {{$item['icon']}}" aria-hidden="true"></i>
                  <p>
                    <span class="sip-nav-label" title="{{ $item['name'] }}">{{ $item['name'] }}</span>
                    @if ($hasChildren)
                    <i class="right fas fa-angle-left" aria-hidden="true"></i>
                    @endif
                  </p>
                </a>
                @if ($hasChildren)
                <ul class="nav nav-treeview" @if ($isOpen) style="display: block;" @endif>
                  @foreach ($item["children"] as $child)
                      @canany($child["permision"])
                        @php $childIsActive = $routeActive($child['src'] ?? null); @endphp
                        <li class="nav-item">
                          <a href="{{$child['src']!='#'?route($child['src']):'#'}}" class="nav-link {{ $childIsActive ? 'active' : '' }}"
                            aria-label="{{ $child['name'] }}"
                            @if ($childIsActive) aria-current="page" @endif>
                            <i class="{{$child['icon']}} nav-icon" aria-hidden="true"></i>
                            <p><span class="sip-nav-label" title="{{ $child['name'] }}">{{ $child['name'] }}</span></p>
                          </a>
                        </li>
                      @endcanany
                  @endforeach
                </ul>
                @endif
              </li>
              @endcanany
             @endforeach
      </ul>
    </nav>

    <!-- Akun: dipisahkan dari navigasi utama -->
    <ul class="nav nav-pills nav-sidebar flex-column sip-sidebar-account">
      <li class="nav-item">
        <a href="{{route('logout')}}" class="nav-link sip-logout" aria-label="Keluar">
          <i class="nav-icon fas fa-sign-out-alt" aria-hidden="true"></i>
          <p>Keluar</p>
        </a>
      </li>
    </ul>
    <!-- /.sidebar-menu -->
  </div>

  <script>
    // AdminLTE menandai treeview lewat event collapsed/expanded; cerminkan ke aria-expanded.
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.jQuery) {
            return;
        }
        window.jQuery('.nav-sidebar').on('collapsed.lte.treeview expanded.lte.treeview', function () {
            window.jQuery(this).children('.nav-item').each(function () {
                var link = window.jQuery(this).children('.nav-link[aria-expanded]');
                if (link.length) {
                    link.attr('aria-expanded', window.jQuery(this).hasClass('menu-open') ? 'true' : 'false');
                }
            });
        });
    });
  </script>