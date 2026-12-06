@extends('layouts.admin')

@section('title', 'Students & Users')

@section('topbar_actions')
    <button type="button" class="btn btn-primary btn-sm" onclick="openModal('addUserModal')">+ Add User</button>
@endsection

@section('content')

    <!-- Metrics -->
    <div class="grid grid-cols-4" style="margin-bottom: 24px;">
        <div class="card" style="padding: 16px 20px;">
            <div style="font-size: 12px; font-weight: 500; color: var(--text-muted);">Total Accounts</div>
            <div style="font-size: 24px; font-weight: 600; margin-top: 4px; color: var(--text-primary);">{{ $counts['total'] }}</div>
        </div>
        <div class="card" style="padding: 16px 20px;">
            <div style="font-size: 12px; font-weight: 500; color: var(--text-muted);">Vendors</div>
            <div style="font-size: 24px; font-weight: 600; margin-top: 4px; color: #0284c7;">{{ $counts['managers'] }}</div>
        </div>
        <div class="card" style="padding: 16px 20px;">
            <div style="font-size: 12px; font-weight: 500; color: var(--text-muted);">Students / Members</div>
            <div style="font-size: 24px; font-weight: 600; margin-top: 4px; color: #4f46e5;">{{ $counts['members'] }}</div>
        </div>
        <div class="card" style="padding: 16px 20px;">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <div>
                    <div style="font-size: 12px; font-weight: 500; color: var(--text-muted);">Staff &amp; Admins</div>
                    <div style="font-size: 24px; font-weight: 600; margin-top: 4px; color: #7e22ce;">{{ $counts['staff'] + $counts['admin'] }}</div>
                </div>
                <div style="font-size:11.5px; color:var(--text-muted); text-align:right;">
                    {{ $counts['staff'] }} staff<br>{{ $counts['admin'] }} admin
                </div>
            </div>
        </div>
    </div>

    <!-- Filters & Table -->
    @if(!empty($selectedLibrary))
        <div class="alert alert-success" style="background:#eff6ff; color:#1e40af; border-color:#bfdbfe; margin-bottom:16px;">
            <div>
                <strong>Library View: {{ $selectedLibrary->name }}</strong>
                <span style="font-size:12.5px; margin-left:8px;">Showing only the owner and students associated with this specific library, with per-library seats, plans, and spend.</span>
            </div>
            <a href="{{ route('admin.users') }}" class="btn btn-secondary btn-sm">Show All Libraries</a>
        </div>
    @endif

    <div class="card">
        <div class="card-header" style="flex-wrap: wrap; gap: 12px;">
            @php
                $categoryOptions = collect($categories ?? [])->map(fn ($c) => [
                    'value' => $c->slug,
                    'label' => $c->name,
                    'search' => $c->name.' '.$c->slug,
                ])->values()->all();
                $libraryOptions = collect($libraries ?? [])->map(fn ($l) => [
                    'value' => (string) $l->id,
                    'label' => $l->name,
                    'search' => $l->name.' '.($l->category ?? ''),
                ])->values()->all();
                $roleOptions = [
                    ['value' => 'vendor', 'label' => 'Vendor', 'search' => 'vendor manager owner business'],
                    ['value' => 'member', 'label' => 'Member / Student', 'search' => 'member student user'],
                    ['value' => 'staff', 'label' => 'Staff', 'search' => 'staff reception'],
                    ['value' => 'admin', 'label' => 'Admin', 'search' => 'admin administrator'],
                ];
                $statusOptions = [
                    ['value' => 'active', 'label' => 'Active'],
                    ['value' => 'blocked', 'label' => 'Blocked'],
                ];
                $selectedRoleValue = in_array(request('role'), ['manager', 'vendor'], true) ? 'vendor' : request('role');
            @endphp
            <form method="GET" action="{{ route('admin.users') }}" class="filter-bar" style="flex: 1; width: 100%;">
                <input type="text" name="search" class="form-control filter-field-lg" placeholder="Search by name, email, or phone..." value="{{ request('search') }}">
                <div class="filter-field">
                    @include('admin.partials.searchable-select', [
                        'name' => 'category',
                        'value' => request('category'),
                        'allLabel' => 'All Categories',
                        'searchPlaceholder' => 'Search categories...',
                        'options' => $categoryOptions,
                    ])
                </div>
                <div class="filter-field">
                    @include('admin.partials.searchable-select', [
                        'name' => 'library_id',
                        'value' => request('library_id'),
                        'allLabel' => 'All Listings',
                        'searchPlaceholder' => 'Search listings...',
                        'options' => $libraryOptions,
                    ])
                </div>
                <div class="filter-field">
                    @include('admin.partials.searchable-select', [
                        'name' => 'role',
                        'value' => $selectedRoleValue,
                        'allLabel' => 'All Roles',
                        'searchPlaceholder' => 'Search roles...',
                        'options' => $roleOptions,
                    ])
                </div>
                <div class="filter-field">
                    @include('admin.partials.searchable-select', [
                        'name' => 'status',
                        'value' => request('status'),
                        'allLabel' => 'All Statuses',
                        'searchPlaceholder' => 'Search status...',
                        'options' => $statusOptions,
                    ])
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                @if(request()->hasAny(['search', 'category', 'library_id', 'role', 'status']))
                    <a href="{{ route('admin.users') }}" class="btn btn-secondary btn-sm" style="color:var(--text-muted);">Reset</a>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Phone</th>
                        <th>Role</th>
                        <th>{{ !empty($selectedLibrary) ? 'Details in '.$selectedLibrary->name : 'Libraries & Seats' }}</th>
                        <th>Status</th>
                        <th>Activity</th>
                        <th>Joined</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                        @php
                            $scoped = !empty($selectedLibrary) ? ($libraryScopedSummaries[$user->id] ?? null) : null;
                            $userMemberships = $membershipsByLibrary[$user->id] ?? [];
                        @endphp
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div style="width: 32px; height: 32px; border-radius: 50%; background: #eff6ff; border:1px solid #dbeafe; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 12px; color: #2563eb; flex-shrink:0;">
                                        {{ strtoupper(substr($user->name, 0, 1)) }}
                                    </div>
                                    <div>
                                        <div style="font-weight: 500; color: var(--text-primary);">{{ $user->name }}</div>
                                        <div style="font-size: 12px; color: var(--text-muted);">{{ $user->email }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>{{ $user->phone ?? '-' }}</td>
                            <td>
                                @php
                                    $displayRole = in_array($user->role, ['manager', 'vendor'], true) ? 'vendor' : $user->role;
                                @endphp
                                <span class="badge badge-{{ $displayRole }}">{{ $displayRole }}</span>
                            </td>
                            <td>
                                @if(!empty($selectedLibrary))
                                    @if($user->library && (int) $user->library->id === (int) $selectedLibrary->id)
                                        <span class="badge badge-vendor">Vendor of {{ $selectedLibrary->name }}</span>
                                    @elseif($scoped)
                                        <div style="display:flex; flex-wrap:wrap; gap:6px; align-items:center;">
                                            @if(!empty($scoped['current_seat']))
                                                <span class="badge" style="background:#eff6ff; color:#1d4ed8; border-color:#bfdbfe; font-family:monospace;">Seat {{ $scoped['current_seat'] }}</span>
                                            @endif
                                            @if(!empty($scoped['active_subscription']))
                                                <span class="badge badge-active">{{ $scoped['active_subscription']['plan_name'] }} ({{ $scoped['active_subscription']['days_remaining'] }}d)</span>
                                            @endif
                                        </div>
                                    @else
                                        <span style="font-size:12px; color:var(--text-muted);">-</span>
                                    @endif
                                @else
                                    <div style="display:flex; flex-direction:column; gap:4px;">
                                        @if($user->library)
                                            <a href="{{ route('admin.users', ['library_id' => $user->library->id]) }}" style="font-size:11.5px; color:#0284c7; text-decoration:none; font-weight:600;">
                                                🏛️ Owns: {{ $user->library->name }}
                                            </a>
                                        @endif
                                        @foreach($userMemberships as $m)
                                            <a href="{{ route('admin.users', ['library_id' => $m['library_id']]) }}" style="display:inline-flex; align-items:center; gap:5px; font-size:11.5px; color:var(--text-primary); background:#f8fafc; border:1px solid var(--border-color); padding:2px 8px; border-radius:4px; text-decoration:none; width:fit-content;">
                                                <span>📚 {{ $m['library_name'] }}</span>
                                                @if(!empty($m['seat_number']))
                                                    <span style="color:#1d4ed8; font-weight:600;">• {{ $m['seat_number'] }}</span>
                                                @endif
                                                @if(!empty($m['plan_name']))
                                                    <span style="color:#15803d;">({{ $m['plan_name'] }})</span>
                                                @endif
                                            </a>
                                        @endforeach
                                        @if(!$user->library && empty($userMemberships))
                                            <span style="font-size:11.5px; color:var(--text-muted);">No library assigned</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td>
                                <span class="badge badge-{{ $user->status ?? 'active' }}">{{ $user->status ?? 'active' }}</span>
                            </td>
                            <td style="font-size: 12px;">
                                @if(!empty($selectedLibrary) && $scoped)
                                    <span>{{ $scoped['bookings_count'] }} passes</span> •
                                    <span style="font-weight:600; color:#15803d;">₹{{ number_format((float) $scoped['total_paid'], 0) }} paid</span>
                                @else
                                    <span>{{ $user->bookings_count }} passes</span> •
                                    <span>{{ $user->payments_count }} payments</span>
                                @endif
                            </td>
                            <td style="font-size: 12px; color: var(--text-muted);">
                                {{ $user->created_at ? $user->created_at->format('M d, Y') : '-' }}
                            </td>
                            <td style="text-align:right;">
                                @if($user->id !== Auth::id())
                                    <form action="{{ route('admin.users.toggle-status', $user->id) }}" method="POST" style="display:inline;">
                                        @csrf
                                        @if(($user->status ?? 'active') === 'active')
                                            <button type="submit" class="btn btn-secondary btn-sm" style="color:var(--danger);" onclick="return confirm('Block user {{ $user->name }}?')">Block</button>
                                        @else
                                            <button type="submit" class="btn btn-secondary btn-sm" style="color:var(--success);">Activate</button>
                                        @endif
                                    </form>
                                @else
                                    <span style="font-size: 11px; color: var(--text-muted);">(You)</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 32px;">No users found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
            <div style="padding: 14px 20px; border-top: 1px solid var(--border-color);">
                {{ $users->links() }}
            </div>
        @endif
    </div>

    <!-- Add User Modal -->
    <div id="addUserModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Add User Account</h3>
                <button type="button" class="modal-close" onclick="closeModal('addUserModal')">&times;</button>
            </div>
            <form action="{{ route('admin.users.store') }}" method="POST">
                @csrf
                <div class="modal-body">
                    <div class="form-group">
                        <label for="name">Full Name</label>
                        <input type="text" name="name" id="name" class="form-control" placeholder="e.g. Rahul Sharma" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" name="email" id="email" class="form-control" placeholder="e.g. rahul@example.com" required>
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="text" name="phone" id="phone" class="form-control" placeholder="e.g. 9876543210" required>
                    </div>

                    <div class="form-group">
                        <label for="role">User Role</label>
                        <select name="role" id="role" class="form-control" required>
                            <option value="member">Member (Student)</option>
                            <option value="vendor">Vendor (Business Owner)</option>
                            <option value="staff">Staff (Reception)</option>
                            <option value="admin">Administrator</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="password">Password (min 6 characters)</label>
                        <input type="password" name="password" id="password" class="form-control" placeholder="••••••••" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addUserModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create User</button>
                </div>
            </form>
        </div>
    </div>

@endsection
