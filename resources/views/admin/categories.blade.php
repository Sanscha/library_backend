@extends('layouts.admin')

@section('title', 'Categories')

@section('topbar_actions')
    <button type="button" class="btn btn-primary btn-sm" onclick="openModal('addCategoryModal')">+ Add Category</button>
@endsection

@section('content')

    <!-- Metrics Row -->
    <div class="grid grid-cols-4" style="margin-bottom: 24px;">
        <div class="card" style="padding: 16px 20px;">
            <div style="font-size:12px; font-weight:500; color:var(--text-muted);">Total Categories</div>
            <div style="font-size:24px; font-weight:600; margin-top:4px; color:var(--text-primary);">{{ $metrics['total'] }}</div>
            <div style="margin-top:6px; font-size:12px; color:var(--text-muted);">Platform verticals</div>
        </div>

        <div class="card" style="padding: 16px 20px;">
            <div style="font-size:12px; font-weight:500; color:var(--text-muted);">Active Categories</div>
            <div style="font-size:24px; font-weight:600; margin-top:4px; color:#15803d;">{{ $metrics['active'] }}</div>
            <div style="margin-top:6px; font-size:12px; color:var(--text-muted);">Visible in app discovery</div>
        </div>

        <div class="card" style="padding: 16px 20px;">
            <div style="font-size:12px; font-weight:500; color:var(--text-muted);">Hidden / Inactive</div>
            <div style="font-size:24px; font-weight:600; margin-top:4px; color:#b45309;">{{ $metrics['inactive'] }}</div>
            <div style="margin-top:6px; font-size:12px; color:var(--text-muted);">Paused categories</div>
        </div>

        <div class="card" style="padding: 16px 20px;">
            <div style="font-size:12px; font-weight:500; color:var(--text-muted);">Total Listings</div>
            <div style="font-size:24px; font-weight:600; margin-top:4px; color:var(--primary);">{{ $metrics['total_listings'] }}</div>
            <div style="margin-top:6px; font-size:12px; color:var(--text-muted);">Across all categories</div>
        </div>
    </div>

    <!-- Categories Table -->
    <div class="card">
        <div class="card-header" style="flex-wrap:wrap; gap:12px;">
            <div>
                <div class="card-title">Platform Categories ({{ $categories->count() }})</div>
                <div style="font-size:12px; color:var(--text-muted); margin-top:2px;">Add or customize listing categories such as Study Library, Coaching Classes, Hostel &amp; PG, Mess &amp; Dining, or new verticals.</div>
            </div>
            <a href="{{ route('admin.libraries') }}" class="btn btn-secondary btn-sm">View All Listings &rarr;</a>
        </div>

        <div style="padding: 14px 20px; border-bottom: 1px solid var(--border-color); background: #f8fafc;">
            @php
                $categorySelectOptions = collect($allCategories ?? $categories)->map(fn ($c) => [
                    'value' => $c->slug,
                    'label' => $c->name,
                    'search' => $c->name.' '.$c->slug,
                ])->values()->all();
                $catStatusOptions = [
                    ['value' => 'active', 'label' => 'Active'],
                    ['value' => 'inactive', 'label' => 'Inactive'],
                ];
            @endphp
            <form method="GET" action="{{ route('admin.categories') }}" class="filter-bar">
                <input type="text" name="search" class="form-control filter-field-lg" placeholder="Search categories by name, slug, badge..." value="{{ request('search') }}">
                <div class="filter-field">
                    @include('admin.partials.searchable-select', [
                        'name' => 'category',
                        'value' => request('category'),
                        'allLabel' => 'All Categories',
                        'searchPlaceholder' => 'Search category...',
                        'options' => $categorySelectOptions,
                    ])
                </div>
                <div class="filter-field">
                    @include('admin.partials.searchable-select', [
                        'name' => 'status',
                        'value' => request('status'),
                        'allLabel' => 'All Statuses',
                        'searchPlaceholder' => 'Search status...',
                        'options' => $catStatusOptions,
                    ])
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                @if(request()->hasAny(['search', 'category', 'status']))
                    <a href="{{ route('admin.categories') }}" class="btn btn-secondary btn-sm" style="color:var(--text-muted);">Reset</a>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Slug &amp; Icon</th>
                        <th>Badge &amp; Color</th>
                        <th>Listings</th>
                        <th>Order</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($categories as $cat)
                        @php
                            $emoji = match($cat->slug) {
                                'classes' => '🎓',
                                'hostel' => '🏢',
                                'mess' => '🍽️',
                                'library' => '📚',
                                default => '🏷️',
                            };
                        @endphp
                        <tr>
                            <td>
                                <div style="display:flex; align-items:center; gap:10px;">
                                    <div style="width:36px; height:36px; border-radius:8px; background:{{ $cat->color ?? '#FF6B00' }}18; border:1px solid {{ $cat->color ?? '#FF6B00' }}40; display:flex; align-items:center; justify-content:center; font-size:18px;">
                                        {{ $emoji }}
                                    </div>
                                    <div>
                                        <div style="font-weight:600; color:var(--text-primary);">{{ $cat->name }}</div>
                                        <div style="font-size:11.5px; color:var(--text-muted); max-width:280px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="{{ $cat->description }}">
                                            {{ $cat->description ?? 'No description' }}
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <code style="font-size:12px; background:#f1f5f9; padding:2px 6px; border-radius:4px; color:#0f172a;">{{ $cat->slug }}</code>
                                <div style="font-size:11px; color:var(--text-muted); margin-top:3px;">Icon: {{ $cat->icon ?? 'category_rounded' }}</div>
                            </td>
                            <td>
                                @if($cat->badge_text)
                                    <span class="badge" style="background:{{ $cat->color ?? '#FF6B00' }}15; color:{{ $cat->color ?? '#FF6B00' }}; border:1px solid {{ $cat->color ?? '#FF6B00' }}40;">
                                        {{ $cat->badge_text }}
                                    </span>
                                @else
                                    <span style="color:var(--text-muted); font-size:12px;">-</span>
                                @endif
                                <div style="font-size:11px; color:var(--text-muted); margin-top:3px; display:flex; align-items:center; gap:5px;">
                                    <span style="display:inline-block; width:10px; height:10px; border-radius:50%; background:{{ $cat->color ?? '#FF6B00' }};"></span>
                                    {{ $cat->color ?? '#FF6B00' }}
                                </div>
                            </td>
                            <td>
                                <a href="{{ route('admin.libraries', ['category' => $cat->slug]) }}" style="font-weight:600; color:var(--primary); text-decoration:none;">
                                    {{ $cat->libraries_count }} listings
                                </a>
                                <div style="font-size:11px; color:var(--text-muted);">
                                    {{ $cat->active_libraries_count }} active
                                </div>
                            </td>
                            <td>
                                <span style="font-weight:600; color:var(--text-primary);">#{{ $cat->sort_order }}</span>
                            </td>
                            <td>
                                <span class="badge badge-{{ $cat->is_active ? 'active' : 'suspended' }}">
                                    {{ $cat->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:inline-flex; gap:6px; align-items:center;">
                                    <button type="button" class="btn btn-secondary btn-sm"
                                        onclick='openEditCategoryModal(@json($cat))'>
                                        Edit
                                    </button>

                                    <form action="{{ route('admin.categories.toggle', $cat->id) }}" method="POST" style="display:inline;">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">
                                            {{ $cat->is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                    </form>

                                    @if($cat->libraries_count === 0)
                                        <form action="{{ route('admin.categories.destroy', $cat->id) }}" method="POST" style="display:inline;">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Delete category {{ $cat->name }}?')">
                                                Delete
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" style="text-align:center; padding:32px; color:var(--text-muted);">
                                No categories configured yet. Click "+ Add Category" to create one.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Add Category Modal -->
    <div id="addCategoryModal" class="modal">
        <div class="modal-content" style="max-width: 560px; max-height: 90vh; display:flex; flex-direction:column;">
            <div class="modal-header">
                <h3>Add New Category</h3>
                <button type="button" class="modal-close" onclick="closeModal('addCategoryModal')">&times;</button>
            </div>
            <form action="{{ route('admin.categories.store') }}" method="POST" style="display:flex; flex-direction:column; overflow:hidden;">
                @csrf
                <div class="modal-body" style="overflow-y:auto; flex:1;">
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label for="add_cat_name">Category Name *</label>
                            <input type="text" id="add_cat_name" name="name" class="form-control" placeholder="e.g. Coaching Classes" required>
                        </div>
                        <div class="form-group">
                            <label for="add_cat_slug">Slug (optional)</label>
                            <input type="text" id="add_cat_slug" name="slug" class="form-control" placeholder="Auto-generated if blank">
                        </div>
                    </div>

                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label for="add_cat_badge">Badge Text</label>
                            <input type="text" id="add_cat_badge" name="badge_text" class="form-control" placeholder="e.g. Top Batches">
                        </div>
                        <div class="form-group">
                            <label for="add_cat_icon">Icon Name (Flutter Material Icon)</label>
                            <input type="text" id="add_cat_icon" name="icon" class="form-control" value="category_rounded" placeholder="e.g. school_rounded">
                        </div>
                    </div>

                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label for="add_cat_color">Accent Color</label>
                            <input type="color" id="add_cat_color" name="color" class="form-control" value="#FF6B00" style="height:38px; padding:3px;">
                        </div>
                        <div class="form-group">
                            <label for="add_cat_order">Sort Order</label>
                            <input type="number" id="add_cat_order" name="sort_order" class="form-control" value="{{ $categories->max('sort_order') + 1 }}" min="0">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="add_cat_desc">Description</label>
                        <textarea id="add_cat_desc" name="description" class="form-control" rows="3" placeholder="Short description displayed to students in the app..."></textarea>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                            <input type="checkbox" name="is_active" value="1" checked>
                            <span>Active (visible in app &amp; listing forms)</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addCategoryModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Category</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Category Modal -->
    <div id="editCategoryModal" class="modal">
        <div class="modal-content" style="max-width: 560px; max-height: 90vh; display:flex; flex-direction:column;">
            <div class="modal-header">
                <h3>Edit Category</h3>
                <button type="button" class="modal-close" onclick="closeModal('editCategoryModal')">&times;</button>
            </div>
            <form id="editCategoryForm" method="POST" style="display:flex; flex-direction:column; overflow:hidden;">
                @csrf
                @method('PUT')
                <div class="modal-body" style="overflow-y:auto; flex:1;">
                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label for="edit_cat_name">Category Name *</label>
                            <input type="text" id="edit_cat_name" name="name" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_cat_slug">Slug *</label>
                            <input type="text" id="edit_cat_slug" name="slug" class="form-control" required>
                        </div>
                    </div>

                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label for="edit_cat_badge">Badge Text</label>
                            <input type="text" id="edit_cat_badge" name="badge_text" class="form-control">
                        </div>
                        <div class="form-group">
                            <label for="edit_cat_icon">Icon Name</label>
                            <input type="text" id="edit_cat_icon" name="icon" class="form-control">
                        </div>
                    </div>

                    <div class="grid grid-cols-2">
                        <div class="form-group">
                            <label for="edit_cat_color">Accent Color</label>
                            <input type="color" id="edit_cat_color" name="color" class="form-control" style="height:38px; padding:3px;">
                        </div>
                        <div class="form-group">
                            <label for="edit_cat_order">Sort Order</label>
                            <input type="number" id="edit_cat_order" name="sort_order" class="form-control" min="0">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="edit_cat_desc">Description</label>
                        <textarea id="edit_cat_desc" name="description" class="form-control" rows="3"></textarea>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                            <input type="checkbox" id="edit_cat_active" name="is_active" value="1">
                            <span>Active (visible in app &amp; listing forms)</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editCategoryModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Category</button>
                </div>
            </form>
        </div>
    </div>

@endsection

@section('scripts')
<script>
    function openEditCategoryModal(cat) {
        const baseUrl = "{{ url('/admin/categories') }}";
        document.getElementById('editCategoryForm').action = `${baseUrl}/${cat.id}`;
        document.getElementById('edit_cat_name').value = cat.name || '';
        document.getElementById('edit_cat_slug').value = cat.slug || '';
        document.getElementById('edit_cat_badge').value = cat.badge_text || '';
        document.getElementById('edit_cat_icon').value = cat.icon || '';
        document.getElementById('edit_cat_color').value = cat.color || '#FF6B00';
        document.getElementById('edit_cat_order').value = cat.sort_order ?? 0;
        document.getElementById('edit_cat_desc').value = cat.description || '';
        document.getElementById('edit_cat_active').checked = Boolean(cat.is_active);
        openModal('editCategoryModal');
    }
</script>
@endsection
