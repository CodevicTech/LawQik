<header class="admin-topbar">
    <button class="btn btn-light border d-lg-none" type="button" id="sidebarToggle" aria-label="Toggle navigation">
        <i class="bi bi-list"></i>
    </button>

    @if(auth()->user()->hasRole("admin"))
    <form class="search-box d-none d-md-flex" method="GET" action="{{ route('admin.operations', 'search') }}">
        <input class="form-control" type="search" name="term" value="{{ request('term') }}" placeholder="Name, phone, email or reference" aria-label="Search">
    </form>
    @endif

    <div class="ms-auto d-flex align-items-center gap-3">
        <span class="badge badge-admin badge-info d-none d-sm-inline">{{ strtoupper(Auth::user()?->roles()->pluck('name')->join(', ') ?: 'admin') }}</span>

        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-link text-decoration-none admin-user-chip" href="{{ route('admin.profile.edit') }}" title="Edit my profile">
                <span class="admin-avatar">{{ strtoupper(substr(Auth::user()?->name ?? 'A', 0, 1)) }}</span>
                <span class="d-none d-md-inline text-start">
                    <strong class="d-block small">{{ Auth::user()?->name }}</strong>
                    <small class="text-muted d-block">{{ Auth::user()?->email }}</small>
                </span>
            </a>

            <div class="dropdown">
                <button class="btn btn-light border btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
                    <i class="bi bi-gear"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li>
                        <a class="dropdown-item" href="{{ route('admin.profile.edit') }}">
                            <i class="bi bi-person-gear me-2"></i> My profile
                        </a>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="POST" action="{{ url('/admin/logout') }}">
                            @csrf
                            <button class="dropdown-item" type="submit">
                                <i class="bi bi-box-arrow-right me-2"></i> Sign out
                            </button>
                        </form>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</header>
