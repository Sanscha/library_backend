@extends('layouts.admin')

@section('title', $library->name . ' - Listing Details')

@section('topbar_actions')
    <button type="button" class="btn btn-primary btn-sm" onclick="openModal('editListingModal')">Edit Listing &amp; Category Details</button>
@endsection

@section('content')

    <!-- Header & Navigation -->
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 24px; flex-wrap:wrap; gap:12px;">
        <div style="display:flex; align-items:center; gap:12px;">
            <a href="{{ route('admin.libraries') }}" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M15 19l-7-7 7-7"/></svg>
                Back to Listings
            </a>
            <div>
                <h1 style="font-size:22px; font-weight:600; color:var(--text-primary); margin:0;">
                    {{ $library->name }}
                </h1>
                <div style="font-size:12px; color:var(--text-muted); margin-top:2px;">
                    Slug: <code>{{ $library->slug }}</code> &bull; Added {{ $library->created_at->format('M d, Y') }}
                </div>
            </div>
        </div>

        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            @php
                $catStyle = match($library->category) {
                    'classes' => 'background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe;',
                    'hostel' => 'background:#fdf2f8; color:#be185d; border:1px solid #fbcfe8;',
                    'mess' => 'background:#fff7ed; color:#c2410c; border:1px solid #fed7aa;',
                    'library' => 'background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0;',
                    default => 'background:#f1f5f9; color:#334155; border:1px solid #cbd5e1;',
                };
                $catEmoji = match($library->category) {
                    'classes' => '🎓',
                    'hostel' => '🏢',
                    'mess' => '🍽️',
                    'library' => '📚',
                    default => '🏷️',
                };
            @endphp
            <span class="badge" style="{{ $catStyle }}">
                {{ $catEmoji }} {{ $library->categoryModel->name ?? ucfirst($library->category ?? 'Library') }}
            </span>
            <span class="badge badge-{{ $library->status }}">
                {{ str_replace('_', ' ', $library->status) }}
            </span>
            <span class="badge badge-{{ $library->payment_status }}">
                {{ $library->payment_status === 'paid' ? 'Fee Paid' : 'Fee Pending' }}
            </span>

            <button type="button" class="btn btn-secondary btn-sm" onclick="openModal('editListingModal')">
                Edit Details
            </button>

            @if($library->payment_status !== 'paid')
                <form action="{{ route('admin.libraries.verify-payment', $library->id) }}" method="POST" style="display:inline;">
                    @csrf
                    <button type="submit" class="btn btn-primary btn-sm" onclick="return confirm('Verify payment and activate {{ $library->name }}?')">
                        Verify Fee
                    </button>
                </form>
            @endif

            <form action="{{ route('admin.libraries.toggle-status', $library->id) }}" method="POST" style="display:inline;">
                @csrf
                <button type="submit" class="btn btn-secondary btn-sm" onclick="return confirm('Toggle status for {{ $library->name }}?')">
                    {{ $library->status === 'active' ? 'Suspend' : 'Activate' }}
                </button>
            </form>
        </div>
    </div>

    <!-- Seat Statistics Row -->
    <div class="grid grid-cols-4" style="margin-bottom: 24px;">
        <div class="card" style="padding: 16px 20px;">
            <div style="font-size:12px; font-weight:500; color:var(--text-muted);">Total Capacity</div>
            <div style="font-size:24px; font-weight:600; margin-top:4px; color:var(--text-primary);">{{ $seatStats['total'] }} Seats</div>
            <div style="margin-top:6px; font-size:12px; color:var(--text-muted);">Declared capacity</div>
        </div>

        <div class="card" style="padding: 16px 20px;">
            <div style="font-size:12px; font-weight:500; color:var(--text-muted);">Available Seats</div>
            <div style="font-size:24px; font-weight:600; margin-top:4px; color:#15803d;">{{ $seatStats['available'] }}</div>
            <div style="margin-top:6px; font-size:12px; color:var(--text-muted);">Ready for student booking</div>
        </div>

        <div class="card" style="padding: 16px 20px;">
            <div style="font-size:12px; font-weight:500; color:var(--text-muted);">Occupied / Reserved</div>
            <div style="font-size:24px; font-weight:600; margin-top:4px; color:#b45309;">{{ $seatStats['occupied'] + $seatStats['reserved'] }}</div>
            <div style="margin-top:6px; font-size:12px; color:var(--text-muted);">Active study sessions</div>
        </div>

        <div class="card" style="padding: 16px 20px;">
            <div style="font-size:12px; font-weight:500; color:var(--text-muted);">Maintenance / Blocked</div>
            <div style="font-size:24px; font-weight:600; margin-top:4px; color:var(--danger);">{{ $seatStats['maintenance'] }}</div>
            <div style="margin-top:6px; font-size:12px; color:var(--text-muted);">Under maintenance</div>
        </div>
    </div>

    <div class="grid-sidebar-layout" style="margin-bottom:24px;">
        <!-- Left Column: Photos, Listing Info, Timings, Facilities -->
        <div style="display:flex; flex-direction:column; gap:24px;">

            <!-- Photos & Gallery Section -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Listing Photos & Gallery</div>
                    <span style="font-size:12px; color:var(--text-muted);">Uploaded by Library Owner</span>
                </div>
                <div class="card-body">
                    <!-- Main Cover Photo -->
                    <div style="margin-bottom:16px;">
                        <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600; display:block; margin-bottom:6px;">Cover Photo</label>
                        @if($library->image)
                            <div style="width:100%; max-width:380px; height:180px; border-radius:8px; overflow:hidden; border:1px solid var(--border-color); background:#f8fafc;">
                                <img src="{{ str_starts_with($library->image, 'http') ? $library->image : asset('storage/' . $library->image) }}" alt="Cover Photo" style="width:100%; height:100%; object-fit:cover;">
                            </div>
                        @else
                            <div style="padding:20px; background:#f8fafc; border:1px dashed var(--border-color); border-radius:8px; color:var(--text-muted); font-size:13px; text-align:center;">
                                No cover photo uploaded by owner.
                            </div>
                        @endif
                    </div>

                    <!-- Gallery Photos -->
                    <div>
                        <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600; display:block; margin-bottom:6px;">
                            Gallery Photos ({{ is_array($library->gallery) ? count($library->gallery) : 0 }})
                        </label>
                        @if(!empty($library->gallery) && count($library->gallery) > 0)
                            <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap:10px;">
                                @foreach($library->gallery as $photo)
                                    <div style="height:100px; border-radius:6px; overflow:hidden; border:1px solid var(--border-color); background:#f8fafc;">
                                        <img src="{{ str_starts_with($photo, 'http') ? $photo : asset('storage/' . $photo) }}" alt="Gallery photo" style="width:100%; height:100%; object-fit:cover;">
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div style="padding:16px; background:#f8fafc; border:1px dashed var(--border-color); border-radius:8px; color:var(--text-muted); font-size:12px; text-align:center;">
                                No gallery photos uploaded yet.
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Operating Hours & Shift Timings -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Library Operating Hours & Shift Timings</div>
                    <span style="font-size:12px; color:var(--text-muted);">Owner Managed</span>
                </div>
                <div class="card-body">
                    @php
                        $timings = $library->operating_hours ?? [
                            'opening_time' => '07:00',
                            'closing_time' => '22:00',
                            'days_open' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
                            'shifts' => [
                                'morning' => ['start' => '07:00', 'end' => '13:00', 'label' => 'Morning Shift'],
                                'evening' => ['start' => '13:00', 'end' => '19:00', 'label' => 'Evening Shift'],
                                'full_day' => ['start' => '07:00', 'end' => '22:00', 'label' => 'Full Day'],
                            ],
                            'notes' => 'Open 7 days a week.',
                        ];
                    @endphp

                    <div class="grid grid-cols-2" style="gap:16px; margin-bottom:16px;">
                        <div style="padding:12px; background:#f8fafc; border-radius:6px; border:1px solid var(--border-color);">
                            <div style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Daily Operating Hours</div>
                            <div style="font-size:16px; font-weight:600; color:var(--text-primary); margin-top:4px;">
                                {{ $timings['opening_time'] ?? '07:00' }} &mdash; {{ $timings['closing_time'] ?? '22:00' }}
                            </div>
                        </div>

                        <div style="padding:12px; background:#f8fafc; border-radius:6px; border:1px solid var(--border-color);">
                            <div style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Days Open</div>
                            <div style="font-size:13px; font-weight:500; color:var(--text-primary); margin-top:4px;">
                                @if(is_array($timings['days_open'] ?? null))
                                    {{ implode(', ', $timings['days_open']) }}
                                @else
                                    {{ $timings['days_open'] ?? 'Monday to Sunday' }}
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Shifts -->
                    <div>
                        <div style="font-size:12px; font-weight:600; color:var(--text-primary); margin-bottom:8px;">Configured Shift Slots:</div>
                        <div class="grid grid-cols-3" style="gap:10px;">
                            <div style="padding:10px; border-radius:6px; border:1px solid #bfdbfe; background:#eff6ff;">
                                <div style="font-size:11px; font-weight:600; color:#1e40af;">Morning Shift</div>
                                <div style="font-size:13px; font-weight:600; color:#1e3a8a; margin-top:2px;">
                                    {{ $timings['shifts']['morning']['start'] ?? '07:00' }} - {{ $timings['shifts']['morning']['end'] ?? '13:00' }}
                                </div>
                            </div>

                            <div style="padding:10px; border-radius:6px; border:1px solid #fed7aa; background:#fff7ed;">
                                <div style="font-size:11px; font-weight:600; color:#9a3412;">Evening Shift</div>
                                <div style="font-size:13px; font-weight:600; color:#7c2d12; margin-top:2px;">
                                    {{ $timings['shifts']['evening']['start'] ?? '13:00' }} - {{ $timings['shifts']['evening']['end'] ?? '19:00' }}
                                </div>
                            </div>

                            <div style="padding:10px; border-radius:6px; border:1px solid #bbf7d0; background:#f0fdf4;">
                                <div style="font-size:11px; font-weight:600; color:#166534;">Full Day</div>
                                <div style="font-size:13px; font-weight:600; color:#14532d; margin-top:2px;">
                                    {{ $timings['shifts']['full_day']['start'] ?? '07:00' }} - {{ $timings['shifts']['full_day']['end'] ?? '22:00' }}
                                </div>
                            </div>
                        </div>
                    </div>

                    @if(!empty($timings['notes']))
                        <div style="margin-top:12px; font-size:12px; color:var(--text-muted); font-style:italic;">
                            Note: {{ $timings['notes'] }}
                        </div>
                    @endif
                </div>
            </div>

            <!-- Suvidha / Facilities Available -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Library Suvidha (Facilities & Amenities)</div>
                    <span style="font-size:12px; color:var(--text-muted);">Real-time Status</span>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Facility</th>
                                <th>Category</th>
                                <th>Live Status</th>
                                <th>Details</th>
                                <th>Last Checked</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($library->facilities as $fac)
                                <tr>
                                    <td>
                                        <div style="font-weight:500; color:var(--text-primary);">{{ $fac->name }}</div>
                                    </td>
                                    <td>
                                        <span style="font-size:12px; color:var(--text-muted); text-transform:capitalize;">
                                            {{ str_replace('_', ' ', $fac->category) }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($fac->status === 'available')
                                            <span class="badge" style="background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0;">Available</span>
                                        @elseif($fac->status === 'limited')
                                            <span class="badge" style="background:#fffbeb; color:#b45309; border:1px solid #fde68a;">Limited</span>
                                        @elseif($fac->status === 'maintenance')
                                            <span class="badge" style="background:#fef2f2; color:#b91c1c; border:1px solid #fecaca;">Maintenance</span>
                                        @else
                                            <span class="badge" style="background:#f1f5f9; color:#64748b; border:1px solid #e2e8f0;">Unavailable</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div style="font-size:12.5px; color:var(--text-secondary);">
                                            {{ $fac->details ?? 'N/A' }}
                                        </div>
                                    </td>
                                    <td>
                                        <div style="font-size:11.5px; color:var(--text-muted);">
                                            {{ $fac->last_checked_at ? $fac->last_checked_at->diffForHumans() : 'Recently' }}
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">
                                        No facilities recorded yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if($library->category === 'classes')
                <!-- Coaching Classes: Courses & Batches -->
                <div class="card">
                    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                        <div style="display:flex; align-items:center; gap:8px;">
                            <div class="card-title">🎓 Courses Offered & Batch Timings ({{ $library->courses->count() }})</div>
                            @if($library->demo_class_available)
                                <span class="badge" style="background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe;">Demo Classes Available</span>
                            @endif
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" onclick="openModal('addCourseModal')">+ Add Course</button>
                    </div>
                    @if($library->faculty_details || $library->courses_offered || $library->batch_timings)
                        <div style="padding:12px 20px; background:#f8fafc; border-bottom:1px solid var(--border-color); font-size:12.5px; color:var(--text-secondary); display:flex; flex-direction:column; gap:6px;">
                            @if($library->faculty_details)
                                <div><strong>Faculty / Mentors:</strong> {{ $library->faculty_details }}</div>
                            @endif
                            @if(is_array($library->courses_offered) && count($library->courses_offered) > 0)
                                <div><strong>Highlights / Courses:</strong> {{ implode(', ', $library->courses_offered) }}</div>
                            @endif
                        </div>
                    @endif
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th>Course</th>
                                    <th>Code</th>
                                    <th>Duration</th>
                                    <th>Fee</th>
                                    <th>Timing</th>
                                    <th>Status</th>
                                    <th style="text-align:right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($library->courses as $course)
                                    <tr>
                                        <td>
                                            <div style="font-weight:600; color:var(--text-primary);">{{ $course->title }}</div>
                                            @if($course->instructor_name)
                                                <div style="font-size:11px; color:var(--text-muted);">By {{ $course->instructor_name }}</div>
                                            @endif
                                        </td>
                                        <td><code style="font-size:11px;">{{ $course->code ?? 'N/A' }}</code></td>
                                        <td>{{ $course->duration_months ? $course->duration_months . ' Months' : 'Flexible' }}</td>
                                        <td>
                                            <div style="font-weight:600; color:var(--text-primary);">₹{{ number_format($course->fee, 2) }}</div>
                                            @if($course->discounted_fee)
                                                <div style="font-size:11px; color:#15803d;">Offer: ₹{{ number_format($course->discounted_fee, 2) }}</div>
                                            @endif
                                        </td>
                                        <td><span style="font-size:12px;">{{ $course->batch_timing ?? 'Regular' }}</span></td>
                                        <td>
                                            <span class="badge" style="background:{{ $course->status === 'open' ? '#f0fdf4; color:#15803d;' : '#fef2f2; color:#b91c1c;' }}">
                                                {{ ucfirst($course->status) }}
                                            </span>
                                        </td>
                                        <td style="text-align:right;">
                                            <div style="display:inline-flex; gap:6px;">
                                                <button type="button" class="btn btn-secondary btn-sm" onclick='openEditCourseModal(@json($course))'>Edit</button>
                                                <form action="{{ route('admin.libraries.courses.destroy', [$library->id, $course->id]) }}" method="POST" style="display:inline;">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Delete course {{ $course->title }}?')">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" style="text-align:center; padding:20px; color:var(--text-muted);">
                                            No courses added yet. Click "+ Add Course" to add one.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @elseif($library->category === 'hostel')
                <!-- Hostel & PG: Rooms, Beds & Rules -->
                <div class="card">
                    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                        <div style="display:flex; align-items:center; gap:8px;">
                            <div class="card-title">🏢 Hostel Rooms & Bed Availability ({{ $library->hostelRooms->count() }})</div>
                            <span class="badge" style="background:#fdf2f8; color:#be185d;">{{ ucfirst(str_replace('_', ' ', $library->hostel_type ?? 'Co-ed')) }}</span>
                            @if($library->food_included)
                                <span class="badge" style="background:#f0fdf4; color:#15803d;">Meals Included</span>
                            @endif
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" onclick="openModal('addRoomModal')">+ Add Room</button>
                    </div>
                    @if($library->curfew_time || $library->security_deposit || $library->monthly_rent_starting)
                        <div style="padding:12px 20px; background:#f8fafc; border-bottom:1px solid var(--border-color); font-size:12.5px; color:var(--text-secondary); display:flex; gap:20px; flex-wrap:wrap;">
                            @if($library->monthly_rent_starting)
                                <div><strong>Starting Rent:</strong> ₹{{ number_format($library->monthly_rent_starting, 2) }}/mo</div>
                            @endif
                            @if($library->security_deposit)
                                <div><strong>Security Deposit:</strong> ₹{{ number_format($library->security_deposit, 2) }}</div>
                            @endif
                            @if($library->curfew_time)
                                <div><strong>Curfew Time:</strong> {{ $library->curfew_time }}</div>
                            @endif
                        </div>
                    @endif
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th>Room #</th>
                                    <th>Type</th>
                                    <th>Beds (Avail / Total)</th>
                                    <th>Rent / Bed</th>
                                    <th>Features</th>
                                    <th>Status</th>
                                    <th style="text-align:right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($library->hostelRooms as $room)
                                    <tr>
                                        <td><strong style="color:var(--text-primary);">{{ $room->room_number }}</strong></td>
                                        <td style="text-transform:capitalize;">{{ str_replace('_', ' ', $room->room_type) }}</td>
                                        <td>
                                            <span style="font-weight:600; color:{{ $room->available_beds > 0 ? '#15803d' : '#b91c1c' }};">
                                                {{ $room->available_beds }}
                                            </span> / {{ $room->total_beds }}
                                        </td>
                                        <td><strong>₹{{ number_format($room->rent_per_bed, 2) }}</strong>/mo</td>
                                        <td>
                                            <div style="display:flex; gap:4px; font-size:11px;">
                                                @if($room->is_ac) <span style="background:#e0f2fe; color:#0369a1; padding:1px 4px; border-radius:3px;">AC</span> @endif
                                                @if($room->has_attached_bathroom) <span style="background:#f1f5f9; color:#475569; padding:1px 4px; border-radius:3px;">Bath</span> @endif
                                                @if($room->has_balcony) <span style="background:#f1f5f9; color:#475569; padding:1px 4px; border-radius:3px;">Balcony</span> @endif
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge" style="background:{{ $room->status === 'available' ? '#f0fdf4; color:#15803d;' : '#fffbeb; color:#b45309;' }}">
                                                {{ ucfirst($room->status) }}
                                            </span>
                                        </td>
                                        <td style="text-align:right;">
                                            <div style="display:inline-flex; gap:6px;">
                                                <button type="button" class="btn btn-secondary btn-sm" onclick='openEditRoomModal(@json($room))'>Edit</button>
                                                <form action="{{ route('admin.libraries.rooms.destroy', [$library->id, $room->id]) }}" method="POST" style="display:inline;">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Delete room {{ $room->room_number }}?')">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" style="text-align:center; padding:20px; color:var(--text-muted);">
                                            No rooms added yet. Click "+ Add Room" to add one.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @elseif($library->category === 'mess')
                <!-- Student Mess: Menus, Diet & Rates -->
                <div class="card">
                    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                        <div style="display:flex; align-items:center; gap:8px;">
                            <div class="card-title">🍽️ Meal Plans & Menus ({{ $library->messMenus->count() }})</div>
                            <span class="badge" style="background:#fff7ed; color:#c2410c;">{{ ucfirst(str_replace('_', ' ', $library->mess_type ?? 'Veg & Non-Veg')) }}</span>
                            @if($library->delivery_available)
                                <span class="badge" style="background:#f0fdf4; color:#15803d;">Tiffin Delivery Available</span>
                            @endif
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" onclick="openModal('addMenuModal')">+ Add Meal Plan</button>
                    </div>
                    @if($library->monthly_mess_rate || $library->daily_diet_rate)
                        <div style="padding:12px 20px; background:#f8fafc; border-bottom:1px solid var(--border-color); font-size:12.5px; color:var(--text-secondary); display:flex; gap:20px;">
                            @if($library->monthly_mess_rate)
                                <div><strong>Monthly Rate:</strong> ₹{{ number_format($library->monthly_mess_rate, 2) }}/month</div>
                            @endif
                            @if($library->daily_diet_rate)
                                <div><strong>Daily / Per Diet:</strong> ₹{{ number_format($library->daily_diet_rate, 2) }}/meal</div>
                            @endif
                        </div>
                    @endif
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th>Plan Name</th>
                                    <th>Meal Type</th>
                                    <th>Diet</th>
                                    <th>Monthly Price</th>
                                    <th>Per Meal</th>
                                    <th>Items</th>
                                    <th style="text-align:right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($library->messMenus as $menu)
                                    <tr>
                                        <td><strong style="color:var(--text-primary);">{{ $menu->plan_name }}</strong></td>
                                        <td style="text-transform:capitalize;">{{ str_replace('_', ' ', $menu->meal_type ?? 'All') }}</td>
                                        <td>
                                            <span class="badge" style="font-size:11px; {{ $menu->diet_category === 'pure_veg' ? 'background:#f0fdf4; color:#15803d;' : 'background:#fff7ed; color:#c2410c;' }}">
                                                {{ ucfirst(str_replace('_', ' ', $menu->diet_category ?? 'Veg')) }}
                                            </span>
                                        </td>
                                        <td><strong>{{ $menu->price_per_month ? '₹'.number_format($menu->price_per_month, 2) : 'N/A' }}</strong></td>
                                        <td>{{ $menu->price_per_meal ? '₹'.number_format($menu->price_per_meal, 2) : 'N/A' }}</td>
                                        <td style="font-size:12px; color:var(--text-secondary); max-width:200px;">
                                            @if(is_array($menu->menu_items))
                                                {{ implode(', ', $menu->menu_items) }}
                                            @else
                                                {{ $menu->menu_items ?? 'Standard thali items' }}
                                            @endif
                                        </td>
                                        <td style="text-align:right;">
                                            <div style="display:inline-flex; gap:6px;">
                                                <button type="button" class="btn btn-secondary btn-sm" onclick='openEditMenuModal(@json($menu))'>Edit</button>
                                                <form action="{{ route('admin.libraries.menus.destroy', [$library->id, $menu->id]) }}" method="POST" style="display:inline;">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Delete meal plan {{ $menu->plan_name }}?')">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" style="text-align:center; padding:20px; color:var(--text-muted);">
                                            No meal plans added yet. Click "+ Add Meal Plan" to add one.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            <!-- Seat Availability Breakdown & Layout -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Seat Availability & Layout ({{ $library->seats->count() }})</div>
                    <span style="font-size:12px; color:var(--text-muted);">Managed by Library Owner</span>
                </div>
                <div class="card-body">
                    <div style="display:flex; flex-wrap:wrap; gap:8px;">
                        @forelse($library->seats as $seat)
                            <div style="
                                width:56px; 
                                height:52px; 
                                border-radius:6px; 
                                display:flex; 
                                flex-direction:column; 
                                align-items:center; 
                                justify-content:center;
                                font-weight:600;
                                font-size:12px;
                                border:1px solid;
                                @if($seat->status === 'available')
                                    background:#f0fdf4; border-color:#86efac; color:#15803d;
                                @elseif($seat->status === 'occupied')
                                    background:#fef2f2; border-color:#fca5a5; color:#b91c1c;
                                @elseif($seat->status === 'reserved')
                                    background:#fffbeb; border-color:#fde68a; color:#b45309;
                                @else
                                    background:#f1f5f9; border-color:#cbd5e1; color:#64748b;
                                @endif
                            " title="Seat {{ $seat->seat_number }} ({{ $seat->status }})">
                                <div>{{ $seat->seat_number }}</div>
                                <div style="font-size:9px; text-transform:uppercase; font-weight:500;">
                                    {{ substr($seat->status, 0, 3) }}
                                </div>
                            </div>
                        @empty
                            <div style="padding:20px; text-align:center; color:var(--text-muted); width:100%;">
                                No seats configured by the library owner yet.
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>

            <!-- Enrolled Users & Students for this Specific Library -->
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Library Users &amp; Students ({{ $libraryUsers->count() }})</div>
                        <div style="font-size:11.5px; color:var(--text-muted);">Users enrolled, booked, or subscribed specifically at {{ $library->name }}</div>
                    </div>
                    <a href="{{ route('admin.users', ['library_id' => $library->id]) }}" class="btn btn-secondary btn-sm">Filter in Users &rarr;</a>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Student / User</th>
                                <th>Seat</th>
                                <th>Subscription / Plan</th>
                                <th>Passes</th>
                                <th>Paid Here</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($libraryUsers as $lu)
                                <tr>
                                    <td>
                                        <div style="font-weight:600; color:var(--text-primary);">{{ $lu['name'] }}</div>
                                        <div style="font-size:11.5px; color:var(--text-muted);">{{ $lu['email'] }}</div>
                                        @if(!empty($lu['phone']))
                                            <div style="font-size:11.5px; color:var(--text-muted);">{{ $lu['phone'] }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        @if(!empty($lu['current_seat']))
                                            <span class="badge" style="background:#eff6ff; color:#1d4ed8; border-color:#bfdbfe; font-family:monospace;">
                                                {{ $lu['current_seat'] }}
                                            </span>
                                        @else
                                            <span style="font-size:12px; color:var(--text-muted);">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if(!empty($lu['active_subscription']))
                                            <div style="font-weight:500; color:var(--text-primary); font-size:12.5px;">
                                                {{ $lu['active_subscription']['plan_name'] }}
                                            </div>
                                            <div style="font-size:11px; color:var(--text-muted);">
                                                Ends {{ $lu['active_subscription']['end_date'] ?? '-' }}
                                                ({{ $lu['active_subscription']['days_remaining'] }}d left)
                                            </div>
                                        @else
                                            <span style="font-size:12px; color:var(--text-muted);">No plan</span>
                                        @endif
                                    </td>
                                    <td style="font-size:12.5px;">{{ $lu['bookings_count'] }}</td>
                                    <td style="font-weight:600; color:#15803d;">₹{{ number_format((float) $lu['total_paid'], 2) }}</td>
                                    <td>
                                        <span class="badge badge-{{ $lu['status'] ?? 'active' }}">{{ $lu['status'] ?? 'active' }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" style="text-align:center; padding:24px; color:var(--text-muted);">
                                        No students or users have booked or subscribed at this library yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- Right Column: Owner Profile & Listing Info -->
        <div style="display:flex; flex-direction:column; gap:24px;">

            <!-- Vendor / Business Owner Profile Card -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Vendor / Business Owner</div>
                </div>
                <div class="card-body">
                    @if($library->owner)
                        <div style="display:flex; align-items:center; gap:12px; margin-bottom:14px;">
                            <div style="width:44px; height:44px; border-radius:50%; background:#eff6ff; color:#2563eb; display:flex; align-items:center; justify-content:center; font-weight:600; font-size:16px; border:1px solid #bfdbfe;">
                                {{ strtoupper(substr($library->owner->name, 0, 1)) }}
                            </div>
                            <div>
                                <div style="font-weight:600; color:var(--text-primary); font-size:15px;">{{ $library->owner->name }}</div>
                                <div style="font-size:12px; color:var(--text-muted);">Vendor Account</div>
                            </div>
                        </div>

                        <div style="display:flex; flex-direction:column; gap:10px; font-size:13px;">
                            <div>
                                <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Email</label>
                                <div style="color:var(--text-primary); margin-top:2px;">
                                    {{ $library->owner->email }}
                                    @if($library->owner->isEmailVerified())
                                        <span style="color:#15803d; font-size:11px; font-weight:600;">(Verified)</span>
                                    @else
                                        <span style="color:#b45309; font-size:11px;">(Unverified OTP)</span>
                                    @endif
                                </div>
                            </div>

                            <div>
                                <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Phone</label>
                                <div style="color:var(--text-primary); margin-top:2px;">
                                    {{ $library->owner->phone ?? 'N/A' }}
                                </div>
                            </div>

                            <div>
                                <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Account Status</label>
                                <div style="margin-top:2px;">
                                    <span class="badge badge-{{ $library->owner->status }}">
                                        {{ ucfirst($library->owner->status ?? 'active') }}
                                    </span>
                                </div>
                            </div>

                            <div>
                                <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Registered On</label>
                                <div style="color:var(--text-primary); margin-top:2px;">
                                    {{ $library->owner->created_at->format('M d, Y h:i A') }}
                                </div>
                            </div>
                        </div>
                    @else
                        <div style="color:var(--text-muted); font-size:13px;">
                            No owner account currently associated.
                        </div>
                    @endif
                </div>
            </div>

            <!-- Listing Details -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Listing Address & Contact</div>
                </div>
                <div class="card-body">
                    <div style="display:flex; flex-direction:column; gap:12px; font-size:13px;">
                        <div>
                            <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Address</label>
                            <div style="color:var(--text-primary); margin-top:2px; line-height:1.4;">
                                {{ $library->address }}<br>
                                {{ $library->city ?? '' }}{{ $library->state ? ', ' . $library->state : '' }} {{ $library->pincode ?? '' }}
                            </div>
                        </div>

                        <div>
                            <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">GPS Coordinates</label>
                            <div style="color:var(--text-primary); margin-top:2px;">
                                Lat: {{ $library->latitude ?? 'N/A' }} &bull; Lng: {{ $library->longitude ?? 'N/A' }}
                            </div>
                        </div>

                        <div>
                            <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Listing Contact</label>
                            <div style="color:var(--text-primary); margin-top:2px;">
                                @if($library->contact_person)
                                    Contact: {{ $library->contact_person }}<br>
                                @endif
                                Phone: {{ $library->phone ?? 'N/A' }}<br>
                                Email: {{ $library->email ?? 'N/A' }}
                                @if($library->website)
                                    <br>Web: <a href="{{ $library->website }}" target="_blank" style="color:var(--primary);">{{ $library->website }}</a>
                                @endif
                            </div>
                        </div>

                        <div>
                            <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">One-Time Onboarding Fee</label>
                            <div style="font-size:18px; font-weight:700; color:var(--text-primary); margin-top:2px;">
                                ₹{{ number_format($library->registration_fee, 2) }}
                            </div>
                        </div>

                        <div>
                            <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Amenities Tagged</label>
                            <div style="display:flex; flex-wrap:wrap; gap:6px; margin-top:4px;">
                                @if(is_array($library->amenities) && count($library->amenities) > 0)
                                    @foreach($library->amenities as $amenity)
                                        <span style="background:#f1f5f9; padding:2px 8px; border-radius:4px; font-size:11px; border:1px solid #e2e8f0; color:#334155;">
                                            {{ $amenity }}
                                        </span>
                                    @endforeach
                                @else
                                    <span style="color:var(--text-muted); font-size:12px;">None specified</span>
                                @endif
                            </div>
                        </div>

                        <div>
                            <label style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600;">Description</label>
                            <div style="color:var(--text-secondary); margin-top:2px; font-size:12.5px; line-height:1.4;">
                                {{ $library->description ?? 'No description provided.' }}
                            </div>
                        </div>

                        <div style="padding-top:8px; border-top:1px solid var(--border-color);">
                            <button type="button" class="btn btn-primary btn-sm" style="width:100%;" onclick="openModal('editListingModal')">
                                Edit Category &amp; Listing Details
                            </button>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>

    @php
        $batchTimingsStr = '';
        if (is_array($library->batch_timings)) {
            $batchTimingsStr = collect($library->batch_timings)->map(function ($b) {
                if (is_array($b)) {
                    return trim(($b['batch'] ?? '').' '.($b['time'] ?? ''));
                }
                return (string) $b;
            })->filter()->implode(', ');
        }
    @endphp

    <!-- Edit Listing & Category Details Modal -->
    <div id="editListingModal" class="modal">
        <div class="modal-content" style="max-width: 760px; max-height: 92vh; display:flex; flex-direction:column;">
            <div class="modal-header">
                <h3>Edit Listing &amp; Category Details</h3>
                <button type="button" class="modal-close" onclick="closeModal('editListingModal')">&times;</button>
            </div>
            <form action="{{ route('admin.libraries.update', $library->id) }}" method="POST" enctype="multipart/form-data" style="display:flex; flex-direction:column; overflow:hidden;">
                @csrf
                @method('PUT')
                <div class="modal-body" style="overflow-y:auto; flex:1;">
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label for="edit_listing_category">Category *</label>
                            <select id="edit_listing_category" name="category" class="form-control" onchange="toggleEditCategoryFields(this.value)" required>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->slug }}" {{ $library->category === $cat->slug ? 'selected' : '' }}>
                                        {{ $cat->name }} ({{ $cat->slug }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="edit_listing_name">Listing Name *</label>
                            <input type="text" id="edit_listing_name" name="name" class="form-control" value="{{ $library->name }}" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Full Address *</label>
                        <input type="text" name="address" class="form-control" value="{{ $library->address }}" required>
                    </div>

                    <div class="grid grid-cols-3">
                        <div class="form-group">
                            <label>City</label>
                            <input type="text" name="city" class="form-control" value="{{ $library->city }}">
                        </div>
                        <div class="form-group">
                            <label>State</label>
                            <input type="text" name="state" class="form-control" value="{{ $library->state }}">
                        </div>
                        <div class="form-group">
                            <label>Pincode</label>
                            <input type="text" name="pincode" class="form-control" value="{{ $library->pincode }}">
                        </div>
                    </div>

                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Contact Phone</label>
                            <input type="text" name="phone" class="form-control" value="{{ $library->phone }}">
                        </div>
                        <div class="form-group">
                            <label>Contact Email</label>
                            <input type="email" name="email" class="form-control" value="{{ $library->email }}">
                        </div>
                    </div>

                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Contact Person</label>
                            <input type="text" name="contact_person" class="form-control" value="{{ $library->contact_person }}">
                        </div>
                        <div class="form-group">
                            <label>Website</label>
                            <input type="text" name="website" class="form-control" value="{{ $library->website }}">
                        </div>
                    </div>

                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Cover Image URL</label>
                            <input type="text" name="image" class="form-control" value="{{ $library->image }}">
                        </div>
                        <div class="form-group">
                            <label>Or Upload New Cover</label>
                            <input type="file" name="image_file" class="form-control" accept="image/*">
                        </div>
                    </div>

                    <!-- Library Section -->
                    <div id="edit_cat_library" style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:14px; margin-bottom:14px;">
                        <div style="font-size:12.5px; font-weight:600; color:#15803d; margin-bottom:10px;">📚 Study Library Details</div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label>Total Seating Capacity</label>
                            <input type="number" name="total_seats" class="form-control" value="{{ $library->total_seats }}" min="0">
                        </div>
                    </div>

                    <!-- Classes Section -->
                    <div id="edit_cat_classes" style="background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; padding:14px; margin-bottom:14px;">
                        <div style="font-size:12.5px; font-weight:600; color:#1d4ed8; margin-bottom:10px;">🎓 Coaching Classes Details</div>
                        <div class="form-group">
                            <label>Courses Offered (comma-separated)</label>
                            <input type="text" name="courses_offered" class="form-control" value="{{ is_array($library->courses_offered) ? implode(', ', $library->courses_offered) : '' }}">
                        </div>
                        <div class="form-group">
                            <label>Batch Timings (comma-separated)</label>
                            <input type="text" name="batch_timings" class="form-control" value="{{ $batchTimingsStr }}">
                        </div>
                        <div class="form-group">
                            <label>Faculty &amp; Mentors Summary</label>
                            <textarea name="faculty_details" class="form-control" rows="2">{{ $library->faculty_details }}</textarea>
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                                <input type="checkbox" name="demo_class_available" value="1" {{ $library->demo_class_available ? 'checked' : '' }}>
                                <span>Free Demo Class Available</span>
                            </label>
                        </div>
                    </div>

                    <!-- Hostel Section -->
                    <div id="edit_cat_hostel" style="background:#fdf2f8; border:1px solid #fbcfe8; border-radius:8px; padding:14px; margin-bottom:14px;">
                        <div style="font-size:12.5px; font-weight:600; color:#be185d; margin-bottom:10px;">🏢 Hostel &amp; PG Details</div>
                        <div class="grid grid-cols-3">
                            <div class="form-group">
                                <label>Hostel Type</label>
                                <select name="hostel_type" class="form-control">
                                    <option value="boys" {{ $library->hostel_type === 'boys' ? 'selected' : '' }}>Boys Only</option>
                                    <option value="girls" {{ $library->hostel_type === 'girls' ? 'selected' : '' }}>Girls Only</option>
                                    <option value="co_ed" {{ $library->hostel_type === 'co_ed' ? 'selected' : '' }}>Co-ed</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Starting Rent (₹)</label>
                                <input type="number" step="0.01" name="monthly_rent_starting" class="form-control" value="{{ $library->monthly_rent_starting }}">
                            </div>
                            <div class="form-group">
                                <label>Security Deposit (₹)</label>
                                <input type="number" step="0.01" name="security_deposit" class="form-control" value="{{ $library->security_deposit }}">
                            </div>
                        </div>
                        <div class="grid grid-cols-2">
                            <div class="form-group">
                                <label>Room Types (comma-separated)</label>
                                <input type="text" name="room_types" class="form-control" value="{{ is_array($library->room_types) ? implode(', ', $library->room_types) : '' }}">
                            </div>
                            <div class="form-group">
                                <label>Curfew Time</label>
                                <input type="text" name="curfew_time" class="form-control" value="{{ $library->curfew_time }}">
                            </div>
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                                <input type="checkbox" name="food_included" value="1" {{ $library->food_included ? 'checked' : '' }}>
                                <span>Meals / Food Included</span>
                            </label>
                        </div>
                    </div>

                    <!-- Mess Section -->
                    <div id="edit_cat_mess" style="background:#fff7ed; border:1px solid #fed7aa; border-radius:8px; padding:14px; margin-bottom:14px;">
                        <div style="font-size:12.5px; font-weight:600; color:#c2410c; margin-bottom:10px;">🍽️ Student Mess &amp; Dining Details</div>
                        <div class="grid grid-cols-3">
                            <div class="form-group">
                                <label>Mess Type</label>
                                <select name="mess_type" class="form-control">
                                    <option value="pure_veg" {{ $library->mess_type === 'pure_veg' ? 'selected' : '' }}>Pure Veg</option>
                                    <option value="veg_non_veg" {{ $library->mess_type === 'veg_non_veg' ? 'selected' : '' }}>Veg &amp; Non-Veg</option>
                                    <option value="jain" {{ $library->mess_type === 'jain' ? 'selected' : '' }}>Jain Special</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Monthly Mess Rate (₹)</label>
                                <input type="number" step="0.01" name="monthly_mess_rate" class="form-control" value="{{ $library->monthly_mess_rate }}">
                            </div>
                            <div class="form-group">
                                <label>Daily / Per Diet Rate (₹)</label>
                                <input type="number" step="0.01" name="daily_diet_rate" class="form-control" value="{{ $library->daily_diet_rate }}">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Meal Offerings (comma-separated)</label>
                            <input type="text" name="meal_offerings" class="form-control" value="{{ is_array($library->meal_offerings) ? implode(', ', $library->meal_offerings) : '' }}">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                                <input type="checkbox" name="delivery_available" value="1" {{ $library->delivery_available ? 'checked' : '' }}>
                                <span>Tiffin Delivery Available</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Amenities (comma-separated)</label>
                        <input type="text" name="amenities" class="form-control" value="{{ is_array($library->amenities) ? implode(', ', $library->amenities) : '' }}">
                    </div>

                    <div class="form-group">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="2">{{ $library->description }}</textarea>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                            <input type="checkbox" name="is_featured" value="1" {{ $library->is_featured ? 'checked' : '' }}>
                            <span>Featured Listing</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editListingModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Add Course Modal -->
    <div id="addCourseModal" class="modal">
        <div class="modal-content" style="max-width: 580px; max-height: 90vh; display:flex; flex-direction:column;">
            <div class="modal-header">
                <h3>Add New Course</h3>
                <button type="button" class="modal-close" onclick="closeModal('addCourseModal')">&times;</button>
            </div>
            <form action="{{ route('admin.libraries.courses.store', $library->id) }}" method="POST" style="display:flex; flex-direction:column; overflow:hidden;">
                @csrf
                <div class="modal-body" style="overflow-y:auto; flex:1;">
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Course Title *</label>
                            <input type="text" name="title" class="form-control" placeholder="e.g. UPSC Prelims + Mains" required>
                        </div>
                        <div class="form-group">
                            <label>Course Code</label>
                            <input type="text" name="code" class="form-control" placeholder="e.g. UPSC-2027">
                        </div>
                    </div>
                    <div class="grid grid-cols-3">
                        <div class="form-group">
                            <label>Fee (₹) *</label>
                            <input type="number" step="0.01" name="fee" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Discounted Fee (₹)</label>
                            <input type="number" step="0.01" name="discounted_fee" class="form-control">
                        </div>
                        <div class="form-group">
                            <label>Duration (Months)</label>
                            <input type="number" name="duration_months" class="form-control" value="6" min="1">
                        </div>
                    </div>
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Batch Timing</label>
                            <input type="text" name="batch_timing" class="form-control" placeholder="08:00 AM - 11:30 AM">
                        </div>
                        <div class="form-group">
                            <label>Instructor / Faculty</label>
                            <input type="text" name="instructor_name" class="form-control" placeholder="Prof. Sharma">
                        </div>
                    </div>
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Max Students</label>
                            <input type="number" name="max_students" class="form-control" min="1" value="60">
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status" class="form-control">
                                <option value="open">Open</option>
                                <option value="ongoing">Ongoing</option>
                                <option value="closed">Closed</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addCourseModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Course</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Course Modal -->
    <div id="editCourseModal" class="modal">
        <div class="modal-content" style="max-width: 580px; max-height: 90vh; display:flex; flex-direction:column;">
            <div class="modal-header">
                <h3>Edit Course</h3>
                <button type="button" class="modal-close" onclick="closeModal('editCourseModal')">&times;</button>
            </div>
            <form id="editCourseForm" method="POST" style="display:flex; flex-direction:column; overflow:hidden;">
                @csrf
                @method('PUT')
                <div class="modal-body" style="overflow-y:auto; flex:1;">
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Course Title *</label>
                            <input type="text" id="edit_course_title" name="title" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Course Code</label>
                            <input type="text" id="edit_course_code" name="code" class="form-control">
                        </div>
                    </div>
                    <div class="grid grid-cols-3">
                        <div class="form-group">
                            <label>Fee (₹) *</label>
                            <input type="number" step="0.01" id="edit_course_fee" name="fee" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Discounted Fee (₹)</label>
                            <input type="number" step="0.01" id="edit_course_discounted_fee" name="discounted_fee" class="form-control">
                        </div>
                        <div class="form-group">
                            <label>Duration (Months)</label>
                            <input type="number" id="edit_course_duration" name="duration_months" class="form-control" min="1">
                        </div>
                    </div>
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Batch Timing</label>
                            <input type="text" id="edit_course_timing" name="batch_timing" class="form-control">
                        </div>
                        <div class="form-group">
                            <label>Instructor / Faculty</label>
                            <input type="text" id="edit_course_instructor" name="instructor_name" class="form-control">
                        </div>
                    </div>
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Max Students</label>
                            <input type="number" id="edit_course_max" name="max_students" class="form-control" min="1">
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select id="edit_course_status" name="status" class="form-control">
                                <option value="open">Open</option>
                                <option value="ongoing">Ongoing</option>
                                <option value="closed">Closed</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Description</label>
                        <textarea id="edit_course_desc" name="description" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                            <input type="checkbox" id="edit_course_active" name="is_active" value="1">
                            <span>Active</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editCourseModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Course</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Add Hostel Room Modal -->
    <div id="addRoomModal" class="modal">
        <div class="modal-content" style="max-width: 580px; max-height: 90vh; display:flex; flex-direction:column;">
            <div class="modal-header">
                <h3>Add Hostel Room</h3>
                <button type="button" class="modal-close" onclick="closeModal('addRoomModal')">&times;</button>
            </div>
            <form action="{{ route('admin.libraries.rooms.store', $library->id) }}" method="POST" style="display:flex; flex-direction:column; overflow:hidden;">
                @csrf
                <div class="modal-body" style="overflow-y:auto; flex:1;">
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Room Number *</label>
                            <input type="text" name="room_number" class="form-control" placeholder="e.g. 101" required>
                        </div>
                        <div class="form-group">
                            <label>Room Type</label>
                            <select name="room_type" class="form-control">
                                <option value="single">Single Private</option>
                                <option value="2_sharing" selected>2 Sharing</option>
                                <option value="3_sharing">3 Sharing</option>
                                <option value="4_sharing">4 Sharing</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-3">
                        <div class="form-group">
                            <label>Total Beds *</label>
                            <input type="number" name="total_beds" class="form-control" value="2" min="1" required>
                        </div>
                        <div class="form-group">
                            <label>Available Beds *</label>
                            <input type="number" name="available_beds" class="form-control" value="2" min="0" required>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status" class="form-control">
                                <option value="available">Available</option>
                                <option value="full">Full</option>
                                <option value="maintenance">Maintenance</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Monthly Rent / Bed (₹) *</label>
                            <input type="number" step="0.01" name="rent_per_bed" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Security Deposit (₹)</label>
                            <input type="number" step="0.01" name="deposit_amount" class="form-control" value="0">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Room Amenities (comma-separated)</label>
                        <input type="text" name="amenities" class="form-control" placeholder="Cupboard, Study Table, Hot Water">
                    </div>
                    <div style="display:flex; gap:16px; flex-wrap:wrap;">
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" name="is_ac" value="1"> AC Room
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" name="has_attached_bathroom" value="1" checked> Attached Bathroom
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" name="has_balcony" value="1"> Balcony
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addRoomModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Room</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Hostel Room Modal -->
    <div id="editRoomModal" class="modal">
        <div class="modal-content" style="max-width: 580px; max-height: 90vh; display:flex; flex-direction:column;">
            <div class="modal-header">
                <h3>Edit Hostel Room</h3>
                <button type="button" class="modal-close" onclick="closeModal('editRoomModal')">&times;</button>
            </div>
            <form id="editRoomForm" method="POST" style="display:flex; flex-direction:column; overflow:hidden;">
                @csrf
                @method('PUT')
                <div class="modal-body" style="overflow-y:auto; flex:1;">
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Room Number *</label>
                            <input type="text" id="edit_room_number" name="room_number" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Room Type</label>
                            <select id="edit_room_type" name="room_type" class="form-control">
                                <option value="single">Single Private</option>
                                <option value="2_sharing">2 Sharing</option>
                                <option value="3_sharing">3 Sharing</option>
                                <option value="4_sharing">4 Sharing</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-3">
                        <div class="form-group">
                            <label>Total Beds *</label>
                            <input type="number" id="edit_room_total_beds" name="total_beds" class="form-control" min="1" required>
                        </div>
                        <div class="form-group">
                            <label>Available Beds *</label>
                            <input type="number" id="edit_room_avail_beds" name="available_beds" class="form-control" min="0" required>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select id="edit_room_status" name="status" class="form-control">
                                <option value="available">Available</option>
                                <option value="full">Full</option>
                                <option value="maintenance">Maintenance</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Monthly Rent / Bed (₹) *</label>
                            <input type="number" step="0.01" id="edit_room_rent" name="rent_per_bed" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Security Deposit (₹)</label>
                            <input type="number" step="0.01" id="edit_room_deposit" name="deposit_amount" class="form-control">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Room Amenities (comma-separated)</label>
                        <input type="text" id="edit_room_amenities" name="amenities" class="form-control">
                    </div>
                    <div style="display:flex; gap:16px; flex-wrap:wrap;">
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" id="edit_room_ac" name="is_ac" value="1"> AC Room
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" id="edit_room_bath" name="has_attached_bathroom" value="1"> Attached Bathroom
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" id="edit_room_balcony" name="has_balcony" value="1"> Balcony
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editRoomModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Room</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Add Mess Menu Modal -->
    <div id="addMenuModal" class="modal">
        <div class="modal-content" style="max-width: 580px; max-height: 90vh; display:flex; flex-direction:column;">
            <div class="modal-header">
                <h3>Add Mess Meal Plan</h3>
                <button type="button" class="modal-close" onclick="closeModal('addMenuModal')">&times;</button>
            </div>
            <form action="{{ route('admin.libraries.menus.store', $library->id) }}" method="POST" style="display:flex; flex-direction:column; overflow:hidden;">
                @csrf
                <div class="modal-body" style="overflow-y:auto; flex:1;">
                    <div class="form-group">
                        <label>Plan Name *</label>
                        <input type="text" name="plan_name" class="form-control" placeholder="e.g. Monthly Unlimited Thali Pass" required>
                    </div>
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Meal Type</label>
                            <select name="meal_type" class="form-control">
                                <option value="breakfast">Breakfast</option>
                                <option value="lunch">Lunch</option>
                                <option value="dinner">Dinner</option>
                                <option value="lunch_and_dinner" selected>Lunch &amp; Dinner</option>
                                <option value="all_three">All Three Meals</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Diet Category</label>
                            <select name="diet_category" class="form-control">
                                <option value="pure_veg">Pure Veg</option>
                                <option value="veg_non_veg">Veg &amp; Non-Veg</option>
                                <option value="jain">Jain</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Monthly Price (₹)</label>
                            <input type="number" step="0.01" name="price_per_month" class="form-control" placeholder="2800">
                        </div>
                        <div class="form-group">
                            <label>Per Meal Price (₹)</label>
                            <input type="number" step="0.01" name="price_per_meal" class="form-control" placeholder="80">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Menu Items (comma-separated)</label>
                        <textarea name="menu_items" class="form-control" rows="2" placeholder="4 Chapatis, Rice, Dal, 2 Sabzi, Salad, Sweet"></textarea>
                    </div>
                    <div style="display:flex; gap:16px;">
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" name="delivery_available" value="1"> Tiffin Delivery Available
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" name="is_active" value="1" checked> Active
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addMenuModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Meal Plan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Mess Menu Modal -->
    <div id="editMenuModal" class="modal">
        <div class="modal-content" style="max-width: 580px; max-height: 90vh; display:flex; flex-direction:column;">
            <div class="modal-header">
                <h3>Edit Mess Meal Plan</h3>
                <button type="button" class="modal-close" onclick="closeModal('editMenuModal')">&times;</button>
            </div>
            <form id="editMenuForm" method="POST" style="display:flex; flex-direction:column; overflow:hidden;">
                @csrf
                @method('PUT')
                <div class="modal-body" style="overflow-y:auto; flex:1;">
                    <div class="form-group">
                        <label>Plan Name *</label>
                        <input type="text" id="edit_menu_name" name="plan_name" class="form-control" required>
                    </div>
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Meal Type</label>
                            <select id="edit_menu_meal_type" name="meal_type" class="form-control">
                                <option value="breakfast">Breakfast</option>
                                <option value="lunch">Lunch</option>
                                <option value="dinner">Dinner</option>
                                <option value="lunch_and_dinner">Lunch &amp; Dinner</option>
                                <option value="all_three">All Three Meals</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Diet Category</label>
                            <select id="edit_menu_diet" name="diet_category" class="form-control">
                                <option value="pure_veg">Pure Veg</option>
                                <option value="veg_non_veg">Veg &amp; Non-Veg</option>
                                <option value="jain">Jain</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label>Monthly Price (₹)</label>
                            <input type="number" step="0.01" id="edit_menu_month_price" name="price_per_month" class="form-control">
                        </div>
                        <div class="form-group">
                            <label>Per Meal Price (₹)</label>
                            <input type="number" step="0.01" id="edit_menu_meal_price" name="price_per_meal" class="form-control">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Menu Items (comma-separated)</label>
                        <textarea id="edit_menu_items" name="menu_items" class="form-control" rows="2"></textarea>
                    </div>
                    <div style="display:flex; gap:16px;">
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" id="edit_menu_delivery" name="delivery_available" value="1"> Tiffin Delivery Available
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" id="edit_menu_active" name="is_active" value="1"> Active
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editMenuModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Meal Plan</button>
                </div>
            </form>
        </div>
    </div>

@endsection

@section('scripts')
<script>
    function toggleEditCategoryFields(cat) {
        const map = {
            library: document.getElementById('edit_cat_library'),
            classes: document.getElementById('edit_cat_classes'),
            hostel: document.getElementById('edit_cat_hostel'),
            mess: document.getElementById('edit_cat_mess'),
        };
        Object.keys(map).forEach(k => {
            if (map[k]) map[k].style.display = (k === cat) ? 'block' : 'none';
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        const el = document.getElementById('edit_listing_category');
        if (el) toggleEditCategoryFields(el.value);
    });

    function openEditCourseModal(course) {
        const base = "{{ url('/admin/libraries/' . $library->id . '/courses') }}";
        document.getElementById('editCourseForm').action = `${base}/${course.id}`;
        document.getElementById('edit_course_title').value = course.title || '';
        document.getElementById('edit_course_code').value = course.code || '';
        document.getElementById('edit_course_fee').value = course.fee ?? 0;
        document.getElementById('edit_course_discounted_fee').value = course.discounted_fee ?? '';
        document.getElementById('edit_course_duration').value = course.duration_months ?? 6;
        document.getElementById('edit_course_timing').value = course.batch_timing || '';
        document.getElementById('edit_course_instructor').value = course.instructor_name || '';
        document.getElementById('edit_course_max').value = course.max_students ?? '';
        document.getElementById('edit_course_status').value = course.status || 'open';
        document.getElementById('edit_course_desc').value = course.description || '';
        document.getElementById('edit_course_active').checked = Boolean(course.is_active);
        openModal('editCourseModal');
    }

    function openEditRoomModal(room) {
        const base = "{{ url('/admin/libraries/' . $library->id . '/hostel-rooms') }}";
        document.getElementById('editRoomForm').action = `${base}/${room.id}`;
        document.getElementById('edit_room_number').value = room.room_number || '';
        document.getElementById('edit_room_type').value = room.room_type || '2_sharing';
        document.getElementById('edit_room_total_beds').value = room.total_beds ?? 1;
        document.getElementById('edit_room_avail_beds').value = room.available_beds ?? 0;
        document.getElementById('edit_room_status').value = room.status || 'available';
        document.getElementById('edit_room_rent').value = room.rent_per_bed ?? 0;
        document.getElementById('edit_room_deposit').value = room.deposit_amount ?? 0;
        document.getElementById('edit_room_amenities').value = Array.isArray(room.amenities) ? room.amenities.join(', ') : (room.amenities || '');
        document.getElementById('edit_room_ac').checked = Boolean(room.is_ac);
        document.getElementById('edit_room_bath').checked = Boolean(room.has_attached_bathroom);
        document.getElementById('edit_room_balcony').checked = Boolean(room.has_balcony);
        openModal('editRoomModal');
    }

    function openEditMenuModal(menu) {
        const base = "{{ url('/admin/libraries/' . $library->id . '/mess-menus') }}";
        document.getElementById('editMenuForm').action = `${base}/${menu.id}`;
        document.getElementById('edit_menu_name').value = menu.plan_name || '';
        document.getElementById('edit_menu_meal_type').value = menu.meal_type || 'lunch_and_dinner';
        document.getElementById('edit_menu_diet').value = menu.diet_category || 'pure_veg';
        document.getElementById('edit_menu_month_price').value = menu.price_per_month ?? '';
        document.getElementById('edit_menu_meal_price').value = menu.price_per_meal ?? '';
        document.getElementById('edit_menu_items').value = Array.isArray(menu.menu_items) ? menu.menu_items.join(', ') : (menu.menu_items || '');
        document.getElementById('edit_menu_delivery').checked = Boolean(menu.delivery_available);
        document.getElementById('edit_menu_active').checked = Boolean(menu.is_active);
        openModal('editMenuModal');
    }
</script>
@endsection
