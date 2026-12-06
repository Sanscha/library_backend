@extends('layouts.admin')

@section('title', 'Listings & Owners')

@section('topbar_actions')
    <a href="{{ route('admin.categories') }}" class="btn btn-secondary btn-sm">Manage Categories</a>
    <button type="button" class="btn btn-primary btn-sm" onclick="openModal('addListingModal')">+ Add Listing</button>
@endsection

@section('content')

    <!-- Metrics Row -->
    <div class="grid grid-cols-4" style="margin-bottom: 24px;">
        <div class="card" style="padding: 16px 20px;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                <div>
                    <div style="font-size:12px; font-weight:500; color:var(--text-muted);">Total Libraries</div>
                    <div style="font-size:24px; font-weight:600; margin-top:4px; color:var(--text-primary);">{{ $metrics['total'] }}</div>
                </div>
                <div style="width:36px; height:36px; border-radius:6px; background:var(--primary-light); color:var(--primary); display:flex; align-items:center; justify-content:center;">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20M4 19.5A2.5 2.5 0 0 0 6.5 22H20V2H6.5A2.5 2.5 0 0 0 4 4.5v15zM8 7h8M8 11h6"/></svg>
                </div>
            </div>
            <div style="margin-top:10px; font-size:12px; color:var(--text-muted);">
                Onboarded branches
            </div>
        </div>

        <div class="card" style="padding: 16px 20px;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                <div>
                    <div style="font-size:12px; font-weight:500; color:var(--text-muted);">Active Branches</div>
                    <div style="font-size:24px; font-weight:600; margin-top:4px; color:#15803d;">{{ $metrics['active'] }}</div>
                </div>
                <div style="width:36px; height:36px; border-radius:6px; background:#f0fdf4; color:#15803d; display:flex; align-items:center; justify-content:center;">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
            </div>
            <div style="margin-top:10px; font-size:12px; color:var(--text-muted);">
                Discoverable in app
            </div>
        </div>

        <div class="card" style="padding: 16px 20px;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                <div>
                    <div style="font-size:12px; font-weight:500; color:var(--text-muted);">Pending Payment</div>
                    <div style="font-size:24px; font-weight:600; margin-top:4px; color:#b45309;">{{ $metrics['pending_payment'] }}</div>
                </div>
                <div style="width:36px; height:36px; border-radius:6px; background:#fffbeb; color:#b45309; display:flex; align-items:center; justify-content:center;">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
                </div>
            </div>
            <div style="margin-top:10px; font-size:12px; color:var(--text-muted);">
                Awaiting fee confirmation
            </div>
        </div>

        <div class="card" style="padding: 16px 20px;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                <div>
                    <div style="font-size:12px; font-weight:500; color:var(--text-muted);">Onboarding Revenue</div>
                    <div style="font-size:24px; font-weight:600; margin-top:4px; color:var(--text-primary);">₹{{ number_format($metrics['reg_revenue'], 2) }}</div>
                </div>
                <div style="width:36px; height:36px; border-radius:6px; background:var(--info-light); color:var(--info); display:flex; align-items:center; justify-content:center;">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="M2 10h20M7 15h.01M11 15h2"/></svg>
                </div>
            </div>
            <div style="margin-top:10px; font-size:12px; color:var(--text-muted);">
                Registration fees collected
            </div>
        </div>
    </div>

    <!-- Category Quick Tabs -->
    <div style="display:flex; gap:10px; margin-bottom:16px; flex-wrap:wrap; align-items:center;">
        <a href="{{ route('admin.libraries', array_merge(request()->except('category', 'page'), [])) }}" 
           class="btn btn-sm {{ !request('category') ? 'btn-primary' : 'btn-secondary' }}" style="display:inline-flex; align-items:center; gap:6px;">
            <span>All Listings</span>
            <span style="background:rgba(255,255,255,0.25); border-radius:12px; padding:1px 6px; font-size:11px;">{{ $metrics['total'] }}</span>
        </a>
        @foreach($categories as $cat)
            @php
                $emoji = match($cat->slug) {
                    'classes' => '🎓',
                    'hostel' => '🏢',
                    'mess' => '🍽️',
                    'library' => '📚',
                    default => '🏷️',
                };
            @endphp
            <a href="{{ route('admin.libraries', array_merge(request()->except('category', 'page'), ['category' => $cat->slug])) }}" 
               class="btn btn-sm {{ request('category') === $cat->slug ? 'btn-primary' : 'btn-secondary' }}" style="display:inline-flex; align-items:center; gap:6px;">
                <span>{{ $emoji }} {{ $cat->name }}</span>
                <span style="opacity:0.85; border-radius:12px; padding:1px 6px; font-size:11px;">{{ $cat->libraries_count ?? ($metrics[$cat->slug] ?? 0) }}</span>
            </a>
        @endforeach
    </div>

    <!-- Filters & Search Bar -->
    <div class="card" style="margin-bottom: 20px;">
        <div class="card-body" style="padding: 14px 20px;">
            <form action="{{ route('admin.libraries') }}" method="GET" class="filter-bar">
                <div class="filter-field-lg">
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search by name, owner, city, phone...">
                </div>

                <div class="filter-field">
                    @include('admin.partials.searchable-select', [
                        'name' => 'category',
                        'value' => request('category'),
                        'allLabel' => 'Category: All',
                        'searchPlaceholder' => 'Search categories...',
                        'options' => $categories->map(fn ($cat) => [
                            'value' => $cat->slug,
                            'label' => $cat->name,
                            'search' => $cat->name.' '.$cat->slug,
                        ])->values()->all(),
                    ])
                </div>

                <div class="filter-field">
                    <select name="status" class="form-control" onchange="this.form.submit()">
                        <option value="">Status: All</option>
                        <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="pending_payment" {{ request('status') === 'pending_payment' ? 'selected' : '' }}>Pending Payment</option>
                        <option value="suspended" {{ request('status') === 'suspended' ? 'selected' : '' }}>Suspended</option>
                    </select>
                </div>

                <div class="filter-field">
                    <select name="payment_status" class="form-control" onchange="this.form.submit()">
                        <option value="">Payment: All</option>
                        <option value="paid" {{ request('payment_status') === 'paid' ? 'selected' : '' }}>Paid</option>
                        <option value="unpaid" {{ request('payment_status') === 'unpaid' ? 'selected' : '' }}>Unpaid</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                @if(request()->hasAny(['search', 'category', 'status', 'payment_status']))
                    <a href="{{ route('admin.libraries') }}" class="btn btn-secondary btn-sm" style="color:var(--text-muted);">Reset</a>
                @endif
            </form>
        </div>
    </div>

    <!-- Libraries Table -->
    <div class="card">
        <div class="card-header">
            <div class="card-title">All Listings & Branches ({{ $libraries->total() }})</div>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Listing / Branch</th>
                        <th>Category</th>
                        <th>Vendor</th>
                        <th>Location</th>
                        <th>Capacity / Offerings</th>
                        <th>Registration Fee</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($libraries as $lib)
                        <tr>
                            <td>
                                <div style="display:flex; align-items:center; gap:10px;">
                                    <div style="width:34px; height:34px; border-radius:6px; background:#eff6ff; color:#2563eb; display:flex; align-items:center; justify-content:center; font-weight:600; font-size:14px; border:1px solid #dbeafe; overflow:hidden;">
                                        @if($lib->image)
                                            <img src="{{ str_starts_with($lib->image, 'http') ? $lib->image : asset('storage/' . $lib->image) }}" alt="{{ $lib->name }}" style="width:100%; height:100%; object-fit:cover;">
                                        @else
                                            {{ strtoupper(substr($lib->name, 0, 1)) }}
                                        @endif
                                    </div>
                                    <div>
                                        <div style="font-weight: 500; color:var(--text-primary);">{{ $lib->name }}</div>
                                        <div style="font-size:11px; color:var(--text-muted);">Slug: {{ $lib->slug }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                @php
                                    $catStyle = match($lib->category) {
                                        'classes' => 'background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe;',
                                        'hostel' => 'background:#fdf2f8; color:#be185d; border:1px solid #fbcfe8;',
                                        'mess' => 'background:#fff7ed; color:#c2410c; border:1px solid #fed7aa;',
                                        'library' => 'background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0;',
                                        default => 'background:#f1f5f9; color:#334155; border:1px solid #cbd5e1;',
                                    };
                                    $catEmoji = match($lib->category) {
                                        'classes' => '🎓',
                                        'hostel' => '🏢',
                                        'mess' => '🍽️',
                                        'library' => '📚',
                                        default => '🏷️',
                                    };
                                @endphp
                                <span class="badge" style="{{ $catStyle }} font-size:11px; font-weight:500;">
                                    {{ $catEmoji }} {{ $lib->categoryModel->name ?? ucfirst($lib->category ?? 'Library') }}
                                </span>
                            </td>
                            <td>
                                @if($lib->owner)
                                    <div>
                                        <div style="font-weight: 500; color:var(--text-primary);">{{ $lib->owner->name }}</div>
                                        <div style="font-size:12px; color:var(--text-muted);">{{ $lib->owner->phone }}</div>
                                        <div style="font-size:11px; color:var(--text-muted); margin-top:1px;">
                                            {{ $lib->owner->email }}
                                            @if($lib->owner->isEmailVerified())
                                                <span style="color:var(--success); font-size:11px; font-weight:500;">(Verified)</span>
                                            @else
                                                <span style="color:var(--warning); font-size:11px;">(Unverified)</span>
                                            @endif
                                        </div>
                                    </div>
                                @else
                                    <span style="color:var(--text-muted);">No owner</span>
                                @endif
                            </td>
                            <td>
                                <div style="color:var(--text-primary); font-size:12.5px;">{{ $lib->city ?? 'N/A' }}{{ $lib->state ? ', ' . $lib->state : '' }}</div>
                                <div style="font-size:11px; color:var(--text-muted); max-width:180px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="{{ $lib->address }}">{{ $lib->address }}</div>
                            </td>
                            <td>
                                @if($lib->category === 'classes')
                                    <div style="font-weight:500; color:var(--text-primary);">
                                        {{ $lib->active_courses_count ?? 0 }} Courses
                                    </div>
                                    <div style="font-size:11.5px; color:var(--text-muted);">
                                        {{ $lib->demo_class_available ? 'Demo Available' : 'Regular Batches' }}
                                    </div>
                                @elseif($lib->category === 'hostel')
                                    <div style="font-weight:500; color:var(--text-primary);">
                                        {{ $lib->total_rooms_count ?? 0 }} Rooms
                                    </div>
                                    <div style="font-size:11.5px; color:var(--text-muted);">
                                        {{ ucfirst($lib->hostel_type ?? 'Co-ed') }}
                                    </div>
                                @elseif($lib->category === 'mess')
                                    <div style="font-weight:500; color:var(--text-primary);">
                                        {{ $lib->active_menus_count ?? 0 }} Meal Plans
                                    </div>
                                    <div style="font-size:11.5px; color:var(--text-muted);">
                                        {{ ucfirst(str_replace('_', ' ', $lib->mess_type ?? 'Veg & Non-Veg')) }}
                                    </div>
                                @else
                                    <div style="font-weight:500; color:var(--text-primary);">
                                        {{ $lib->seats_count ?? $lib->total_seats }} total
                                    </div>
                                    <div style="font-size:11.5px; color:var(--success);">
                                        {{ $lib->available_seats_count }} available
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div style="font-weight:600; color:var(--text-primary); font-size:13px;">₹{{ number_format($lib->registration_fee, 2) }}</div>
                                <div style="margin-top:2px;">
                                    <span class="badge badge-{{ $lib->payment_status }}">
                                        {{ $lib->payment_status === 'paid' ? 'Paid' : 'Unpaid' }}
                                    </span>
                                </div>
                            </td>
                            <td>
                                <span class="badge badge-{{ $lib->status }}">
                                    {{ str_replace('_', ' ', $lib->status) }}
                                </span>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:inline-flex; gap:6px; align-items:center;">
                                    <a href="{{ route('admin.libraries.show', $lib->id) }}" class="btn btn-secondary btn-sm" title="View Listing, Photos, Timings, Suvidha & Seats">
                                        View
                                    </a>

                                    @if($lib->payment_status !== 'paid')
                                        <form action="{{ route('admin.libraries.verify-payment', $lib->id) }}" method="POST" style="display:inline;">
                                            @csrf
                                            <button type="submit" class="btn btn-primary btn-sm" onclick="return confirm('Verify payment and activate {{ $lib->name }}?')">
                                                Verify
                                            </button>
                                        </form>
                                    @endif

                                    <form action="{{ route('admin.libraries.toggle-status', $lib->id) }}" method="POST" style="display:inline;">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm" onclick="return confirm('Change status for {{ $lib->name }}?')">
                                            {{ $lib->status === 'active' ? 'Suspend' : 'Activate' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" style="text-align:center; padding: 32px; color: var(--text-muted);">
                                No listings found for the selected filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($libraries->hasPages())
            <div style="padding: 14px 20px; border-top: 1px solid var(--border-color);">
                {{ $libraries->links() }}
            </div>
        @endif
    </div>

    <!-- Add Listing Modal (Supports Library, Classes, Hostel, Mess & Custom Categories) -->
    <div id="addListingModal" class="modal">
        <div class="modal-content" style="max-width: 760px; max-height: 92vh; display:flex; flex-direction:column;">
            <div class="modal-header">
                <h3>Add New Listing &amp; Category Details</h3>
                <button type="button" class="modal-close" onclick="closeModal('addListingModal')">&times;</button>
            </div>
            <form action="{{ route('admin.libraries.store') }}" method="POST" enctype="multipart/form-data" style="display:flex; flex-direction:column; overflow:hidden;">
                @csrf
                <div class="modal-body" style="overflow-y:auto; flex:1;">
                    <!-- Category & Listing Name -->
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label for="add_listing_category">Category *</label>
                            <select id="add_listing_category" name="category" class="form-control" onchange="toggleCategoryFields(this.value)" required>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->slug }}" {{ request('category', 'library') === $cat->slug ? 'selected' : '' }}>
                                        {{ $cat->name }} ({{ $cat->slug }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="add_listing_name">Listing / Institute / Property Name *</label>
                            <input type="text" id="add_listing_name" name="name" class="form-control" placeholder="e.g. Apex Coaching Academy" required>
                        </div>
                    </div>

                    <!-- Vendor Selection -->
                    <div style="background:#f8fafc; border:1px solid var(--border-color); border-radius:8px; padding:14px; margin-bottom:16px;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; flex-wrap:wrap; gap:8px;">
                            <label style="font-size:12px; font-weight:600; color:var(--text-primary); margin:0;">Vendor Account *</label>
                            <div style="display:flex; gap:14px; font-size:12.5px;">
                                <label style="display:flex; align-items:center; gap:5px; cursor:pointer;">
                                    <input type="radio" name="owner_mode" value="existing" checked onchange="toggleOwnerMode('existing')"> Existing User
                                </label>
                                <label style="display:flex; align-items:center; gap:5px; cursor:pointer;">
                                    <input type="radio" name="owner_mode" value="new" onchange="toggleOwnerMode('new')"> Create New Vendor
                                </label>
                            </div>
                        </div>

                        <div id="owner_existing_fields">
                            <select name="user_id" id="add_listing_user_id" class="form-control">
                                <option value="">Select Vendor...</option>
                                @foreach($managers as $mgr)
                                    <option value="{{ $mgr->id }}">{{ $mgr->name }} ({{ $mgr->email }} - {{ in_array($mgr->role, ['manager', 'vendor']) ? 'vendor' : $mgr->role }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div id="owner_new_fields" style="display:none;">
                            <div class="grid grid-cols-2">
                                <div class="form-group">
                                    <label>Vendor Name *</label>
                                    <input type="text" name="owner_name" class="form-control" placeholder="Full Name">
                                </div>
                                <div class="form-group">
                                    <label>Vendor Phone *</label>
                                    <input type="text" name="owner_phone" class="form-control" placeholder="10-digit phone">
                                </div>
                            </div>
                            <div class="grid grid-cols-2">
                                <div class="form-group" style="margin-bottom:0;">
                                    <label>Vendor Email *</label>
                                    <input type="email" name="owner_email" class="form-control" placeholder="vendor@example.com">
                                </div>
                                <div class="form-group" style="margin-bottom:0;">
                                    <label>Password *</label>
                                    <input type="password" name="owner_password" class="form-control" placeholder="Min 6 characters">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Address & Location -->
                    <div class="form-group">
                        <label for="add_listing_address">Full Street Address *</label>
                        <input type="text" id="add_listing_address" name="address" class="form-control" placeholder="Plot / Building / Landmark" required>
                    </div>

                    <div class="grid grid-cols-3">
                        <div class="form-group">
                            <label>City</label>
                            <input type="text" name="city" class="form-control" placeholder="Pune">
                        </div>
                        <div class="form-group">
                            <label>State</label>
                            <input type="text" name="state" class="form-control" placeholder="Maharashtra">
                        </div>
                        <div class="form-group">
                            <label>Pincode</label>
                            <input type="text" name="pincode" class="form-control" placeholder="411005">
                        </div>
                    </div>

                    <!-- Contact & Media -->
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Contact Phone</label>
                            <input type="text" name="phone" class="form-control" placeholder="98XXXXXXXX">
                        </div>
                        <div class="form-group">
                            <label>Contact Email</label>
                            <input type="email" name="email" class="form-control" placeholder="info@example.com">
                        </div>
                    </div>

                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Contact Person</label>
                            <input type="text" name="contact_person" class="form-control" placeholder="Vendor / Coordinator">
                        </div>
                        <div class="form-group">
                            <label>Website</label>
                            <input type="text" name="website" class="form-control" placeholder="https://...">
                        </div>
                    </div>

                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Cover Image URL (optional)</label>
                            <input type="text" name="image" class="form-control" placeholder="https://...">
                        </div>
                        <div class="form-group">
                            <label>Or Upload Cover Image</label>
                            <input type="file" name="image_file" class="form-control" accept="image/*">
                        </div>
                    </div>

                    <!-- Category-Specific Details -->
                    <div id="cat_fields_library" style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:14px; margin-bottom:14px;">
                        <div style="font-size:12.5px; font-weight:600; color:#15803d; margin-bottom:10px;">📚 Study Library Details</div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label>Total Seating Capacity</label>
                            <input type="number" name="total_seats" class="form-control" value="40" min="0">
                        </div>
                    </div>

                    <div id="cat_fields_classes" style="display:none; background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; padding:14px; margin-bottom:14px;">
                        <div style="font-size:12.5px; font-weight:600; color:#1d4ed8; margin-bottom:10px;">🎓 Coaching Classes Details</div>
                        <div class="form-group">
                            <label>Courses Offered (comma-separated)</label>
                            <input type="text" name="courses_offered" class="form-control" placeholder="UPSC Foundation, MPSC Rajyaseva, Banking PO">
                        </div>
                        <div class="form-group">
                            <label>Batch Timings (comma-separated)</label>
                            <input type="text" name="batch_timings" class="form-control" placeholder="Morning 8 AM - 11 AM, Evening 6 PM - 9 PM">
                        </div>
                        <div class="form-group">
                            <label>Faculty &amp; Mentors Summary</label>
                            <textarea name="faculty_details" class="form-control" rows="2" placeholder="Experienced educators, subject experts..."></textarea>
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                                <input type="checkbox" name="demo_class_available" value="1" checked>
                                <span>Free Demo Class Available</span>
                            </label>
                        </div>
                    </div>

                    <div id="cat_fields_hostel" style="display:none; background:#fdf2f8; border:1px solid #fbcfe8; border-radius:8px; padding:14px; margin-bottom:14px;">
                        <div style="font-size:12.5px; font-weight:600; color:#be185d; margin-bottom:10px;">🏢 Hostel &amp; PG Details</div>
                        <div class="grid grid-cols-3">
                            <div class="form-group">
                                <label>Hostel Type</label>
                                <select name="hostel_type" class="form-control">
                                    <option value="boys">Boys Only</option>
                                    <option value="girls">Girls Only</option>
                                    <option value="co_ed">Co-ed</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Starting Monthly Rent (₹)</label>
                                <input type="number" step="0.01" name="monthly_rent_starting" class="form-control" placeholder="4500">
                            </div>
                            <div class="form-group">
                                <label>Security Deposit (₹)</label>
                                <input type="number" step="0.01" name="security_deposit" class="form-control" placeholder="3000">
                            </div>
                        </div>
                        <div class="grid grid-cols-2">
                            <div class="form-group">
                                <label>Room Types (comma-separated)</label>
                                <input type="text" name="room_types" class="form-control" placeholder="Single Private, 2-Sharing AC, 3-Sharing">
                            </div>
                            <div class="form-group">
                                <label>Curfew / Gate Closing Time</label>
                                <input type="text" name="curfew_time" class="form-control" placeholder="10:30 PM">
                            </div>
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                                <input type="checkbox" name="food_included" value="1">
                                <span>Meals / Food Included in Rent</span>
                            </label>
                        </div>
                    </div>

                    <div id="cat_fields_mess" style="display:none; background:#fff7ed; border:1px solid #fed7aa; border-radius:8px; padding:14px; margin-bottom:14px;">
                        <div style="font-size:12.5px; font-weight:600; color:#c2410c; margin-bottom:10px;">🍽️ Student Mess &amp; Dining Details</div>
                        <div class="grid grid-cols-3">
                            <div class="form-group">
                                <label>Mess Type</label>
                                <select name="mess_type" class="form-control">
                                    <option value="pure_veg">Pure Veg</option>
                                    <option value="veg_non_veg">Veg &amp; Non-Veg</option>
                                    <option value="jain">Jain Special</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Monthly Mess Rate (₹)</label>
                                <input type="number" step="0.01" name="monthly_mess_rate" class="form-control" placeholder="2800">
                            </div>
                            <div class="form-group">
                                <label>Daily / Per Diet Rate (₹)</label>
                                <input type="number" step="0.01" name="daily_diet_rate" class="form-control" placeholder="90">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Meal Offerings (comma-separated)</label>
                            <input type="text" name="meal_offerings" class="form-control" placeholder="Lunch, Dinner, Tiffin Box, Sunday Special">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                                <input type="checkbox" name="delivery_available" value="1">
                                <span>Tiffin Delivery to Hostels Available</span>
                            </label>
                        </div>
                    </div>

                    <!-- Amenities, Description & Status -->
                    <div class="form-group">
                        <label>Amenities / Highlights (comma-separated)</label>
                        <input type="text" name="amenities" class="form-control" placeholder="Wi-Fi, AC, CCTV, Power Backup, RO Water">
                    </div>

                    <div class="form-group">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="2" placeholder="Detailed overview of this listing..."></textarea>
                    </div>

                    <div class="grid grid-cols-3">
                        <div class="form-group">
                            <label>Onboarding Fee (₹)</label>
                            <input type="number" step="0.01" name="registration_fee" class="form-control" value="{{ $defaultRegistrationFee }}">
                        </div>
                        <div class="form-group">
                            <label>Payment Status</label>
                            <select name="payment_status" class="form-control">
                                <option value="paid">Paid</option>
                                <option value="unpaid">Unpaid</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Listing Status</label>
                            <select name="status" class="form-control">
                                <option value="active">Active</option>
                                <option value="pending_payment">Pending Payment</option>
                                <option value="suspended">Suspended</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                            <input type="checkbox" name="is_featured" value="1">
                            <span>Mark as Featured Listing in App</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addListingModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Listing</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Library Details Modal -->
    <div id="libraryDetailsModal" class="modal">
        <div class="modal-content" style="max-width: 540px;">
            <div class="modal-header">
                <h3 id="modalLibraryName">Library Details</h3>
                <button type="button" class="modal-close" onclick="closeModal('libraryDetailsModal')">&times;</button>
            </div>
            <div class="modal-body" id="modalLibraryBody">
                <!-- Dynamically populated -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('libraryDetailsModal')">Close</button>
            </div>
        </div>
    </div>

@endsection

@section('scripts')
<script>
    function showLibraryModal(lib) {
        document.getElementById('modalLibraryName').innerText = lib.name;
        
        let amenitiesHtml = '<span style="color:var(--text-muted); font-size:12px;">None specified</span>';
        if (lib.amenities && Array.isArray(lib.amenities) && lib.amenities.length > 0) {
            amenitiesHtml = lib.amenities.map(a => `<span style="background:#f1f5f9; padding:2px 8px; border-radius:4px; font-size:12px; border:1px solid #e2e8f0; color:#334155;">${a}</span>`).join(' ');
        }

        let ownerHtml = lib.owner ? `
            <div style="margin-top:4px; font-size:13px; color:var(--text-primary);">
                <strong>${lib.owner.name}</strong> • ${lib.owner.phone}<br>
                <span style="color:var(--text-muted);">${lib.owner.email}</span>
            </div>
        ` : 'N/A';

        let html = `
            <div style="display:flex; flex-direction:column; gap:14px;">
                <div>
                    <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Vendor</label>
                    ${ownerHtml}
                </div>
                <div>
                    <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Full Address</label>
                    <div style="font-size:13px; color:var(--text-primary); margin-top:2px;">
                        ${lib.address}<br>
                        ${lib.city || ''} ${lib.state || ''} ${lib.pincode || ''}
                    </div>
                </div>
                <div class="grid grid-cols-2" style="gap:12px;">
                    <div>
                        <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Coordinates</label>
                        <div style="font-size:13px; color:var(--text-primary); margin-top:2px;">
                            ${lib.latitude || '0.00'}, ${lib.longitude || '0.00'}
                        </div>
                    </div>
                    <div>
                        <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Phone / Email</label>
                        <div style="font-size:13px; color:var(--text-primary); margin-top:2px;">
                            ${lib.phone || 'N/A'}<br>${lib.email || 'N/A'}
                        </div>
                    </div>
                </div>
                <div>
                    <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Amenities</label>
                    <div style="display:flex; flex-wrap:wrap; gap:6px; margin-top:4px;">
                        ${amenitiesHtml}
                    </div>
                </div>
                <div>
                    <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Description</label>
                    <div style="font-size:13px; color:var(--text-secondary); margin-top:2px; line-height:1.4;">
                        ${lib.description || 'No description provided.'}
                    </div>
                </div>
            </div>
        `;

        document.getElementById('modalLibraryBody').innerHTML = html;
        openModal('libraryDetailsModal');
    }

    function toggleOwnerMode(mode) {
        const existingBox = document.getElementById('owner_existing_fields');
        const newBox = document.getElementById('owner_new_fields');
        const userSelect = document.getElementById('add_listing_user_id');

        if (mode === 'new') {
            existingBox.style.display = 'none';
            newBox.style.display = 'block';
            if (userSelect) userSelect.removeAttribute('required');
        } else {
            existingBox.style.display = 'block';
            newBox.style.display = 'none';
            if (userSelect) userSelect.setAttribute('required', 'required');
        }
    }

    function toggleCategoryFields(category) {
        const panels = {
            library: document.getElementById('cat_fields_library'),
            classes: document.getElementById('cat_fields_classes'),
            hostel: document.getElementById('cat_fields_hostel'),
            mess: document.getElementById('cat_fields_mess'),
        };

        Object.keys(panels).forEach(key => {
            if (panels[key]) {
                panels[key].style.display = (key === category) ? 'block' : 'none';
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        const catSelect = document.getElementById('add_listing_category');
        if (catSelect) {
            toggleCategoryFields(catSelect.value);
        }
        toggleOwnerMode('existing');
    });
</script>
@endsection
