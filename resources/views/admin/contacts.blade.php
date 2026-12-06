@extends('layouts.admin')

@section('title', 'Contact Inquiries')

@section('content')
    <!-- Summary Metrics -->
    <div class="grid grid-cols-4" style="margin-bottom: 24px;">
        <div class="card" style="padding: 16px 20px;">
            <div style="font-size: 12px; font-weight: 500; color: var(--text-muted);">Total Inquiries</div>
            <div style="font-size: 24px; font-weight: 600; margin-top: 4px; color: var(--text-primary);">{{ $counts['total'] }}</div>
        </div>
        <div class="card" style="padding: 16px 20px;">
            <div style="font-size: 12px; font-weight: 500; color: var(--text-muted);">New / Unread</div>
            <div style="font-size: 24px; font-weight: 600; margin-top: 4px; color: var(--primary);">{{ $counts['new'] }}</div>
        </div>
        <div class="card" style="padding: 16px 20px;">
            <div style="font-size: 12px; font-weight: 500; color: var(--text-muted);">In Progress</div>
            <div style="font-size: 24px; font-weight: 600; margin-top: 4px; color: var(--warning);">{{ $counts['in_progress'] }}</div>
        </div>
        <div class="card" style="padding: 16px 20px;">
            <div style="font-size: 12px; font-weight: 500; color: var(--text-muted);">Resolved</div>
            <div style="font-size: 24px; font-weight: 600; margin-top: 4px; color: var(--success);">{{ $counts['resolved'] }}</div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Contact Us Submissions</h2>
            <form method="GET" action="{{ route('admin.contacts') }}" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                <input
                    type="text"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Search name, email, library..."
                    class="form-control"
                    style="width:220px; padding:7px 11px;"
                >
                <div style="width:165px;">
                    @include('admin.partials.searchable-select', [
                        'name' => 'status',
                        'selected' => $status,
                        'placeholder' => 'All Statuses',
                        'options' => [
                            ['value' => 'all', 'label' => 'All Statuses'],
                            ['value' => 'new', 'label' => 'New'],
                            ['value' => 'in_progress', 'label' => 'In Progress'],
                            ['value' => 'resolved', 'label' => 'Resolved'],
                        ],
                    ])
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                @if($search !== '' || $status !== 'all')
                    <a href="{{ route('admin.contacts') }}" class="btn btn-secondary btn-sm">Reset</a>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Sender</th>
                        <th>Category / Library</th>
                        <th>Message</th>
                        <th>Status</th>
                        <th>Received</th>
                        <th style="text-align:right;">Manage</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($contacts as $contact)
                        <tr>
                            <td>
                                <div style="font-weight:600; color:var(--text-primary);">
                                    {{ $contact->name }}
                                    @if($contact->is_urgent)
                                        <span class="badge" style="background:var(--danger-light); color:var(--danger); border-color:#fecaca; margin-left:4px;">URGENT</span>
                                    @endif
                                </div>
                                <div style="font-size:12px; color:var(--text-muted);">{{ $contact->email }}</div>
                                @if($contact->phone)
                                    <div style="font-size:11.5px; color:var(--text-secondary);">{{ $contact->phone }}</div>
                                @endif
                            </td>
                            <td>
                                <span class="badge badge-info">{{ $contact->category }}</span>
                                @if($contact->library_name)
                                    <div style="font-size:12px; color:var(--text-secondary); margin-top:4px;">{{ $contact->library_name }}</div>
                                @endif
                            </td>
                            <td style="max-width:340px; white-space:normal;">
                                @if($contact->subject)
                                    <div style="font-weight:600; font-size:12.5px; margin-bottom:2px;">{{ $contact->subject }}</div>
                                @endif
                                <div style="font-size:12.5px; color:var(--text-secondary); line-height:1.4;">{{ $contact->message }}</div>
                                @if($contact->admin_note)
                                    <div style="margin-top:6px; padding:6px 8px; background:var(--bg-elevated); border-radius:6px; font-size:11.5px; color:var(--text-primary);">
                                        <strong>Admin Note:</strong> {{ $contact->admin_note }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                @php
                                    $statusClass = match($contact->status) {
                                        'resolved' => 'badge-success',
                                        'in_progress' => 'badge-warning',
                                        default => 'badge-info',
                                    };
                                @endphp
                                <span class="badge {{ $statusClass }}">{{ strtoupper(str_replace('_', ' ', $contact->status)) }}</span>
                            </td>
                            <td style="font-size:12px; color:var(--text-muted);">
                                {{ $contact->created_at?->format('d M Y, h:i A') }}
                            </td>
                            <td style="text-align:right;">
                                <form method="POST" action="{{ route('admin.contacts.update', $contact->id) }}" style="display:flex; gap:6px; justify-content:flex-end; align-items:center; flex-wrap:wrap;">
                                    @csrf
                                    <select name="status" class="form-control" style="width:125px; padding:5px 8px; font-size:12px;">
                                        <option value="new" @selected($contact->status === 'new')>New</option>
                                        <option value="in_progress" @selected($contact->status === 'in_progress')>In Progress</option>
                                        <option value="resolved" @selected($contact->status === 'resolved')>Resolved</option>
                                    </select>
                                    <input
                                        type="text"
                                        name="admin_note"
                                        value="{{ $contact->admin_note }}"
                                        placeholder="Reply / note..."
                                        class="form-control"
                                        style="width:150px; padding:5px 8px; font-size:12px;"
                                    >
                                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="text-align:center; padding:36px; color:var(--text-muted);">
                                No contact inquiries submitted yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($contacts->hasPages())
            <div style="padding:14px 20px; border-top:1px solid var(--border-color);">
                {{ $contacts->links() }}
            </div>
        @endif
    </div>
@endsection
