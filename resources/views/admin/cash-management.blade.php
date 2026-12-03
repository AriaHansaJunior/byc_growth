@extends('layouts.admin')

@section('title', 'Cash Management — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Financial Stewardship & Treasury</span>
        <h1>Cash Management Ledger</h1>
        <p>
            Record member contributions, verify transfer proofs, monitor treasury inflow, and maintain transparent fellowship accounting.
        </p>
    </div>
</div>
@endsection

@section('content')
    {{-- Treasury Summary Card --}}
    <div class="admin-card cash-hero-card" style="background: linear-gradient(135deg, var(--forest) 0%, var(--forest-dark) 100%); color: #fff; margin-bottom: 24px; padding: 24px 28px; border-radius: 20px; box-shadow: var(--shadow);">
        <div class="cash-hero-layout" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
            <div class="cash-hero-info">
                <span class="cash-hero-eyebrow" style="color: var(--lime); font-size: 11px; text-transform: uppercase; letter-spacing: .12em; font-weight: 800; display: block; margin-bottom: 4px;">Treasury Balance (Filtered Total)</span>
                <div class="cash-hero-balance" style="font: 800 clamp(28px, 3.5vw, 42px) 'Manrope', sans-serif; letter-spacing: -.03em; color: #fff; white-space: nowrap;">
                    Rp&nbsp;{{ number_format($totalCash, 0, ',', '.') }}
                </div>
                <small class="cash-hero-sub" style="color: #b8c5bf; font-size: 13px;">Accurate total across all matching transactions in the fellowship treasury</small>
            </div>
            <div class="cash-hero-actions">
                <button type="button" class="button button-primary button-sm btn-quick-record-tx" id="btn-open-record-tx" style="background: var(--lime); color: var(--forest-dark); font-weight: 800; border: none; height: 38px; padding: 0 18px; border-radius: 10px; display: inline-flex; align-items: center;">
                    Record Transaction
                </button>
            </div>
        </div>
    </div>

    {{-- Member Quick Shortcuts --}}
    @if($members->isNotEmpty())
        <div class="admin-card cash-shortcuts-card" style="padding: 14px 20px; margin-bottom: 20px;">
            <div class="cash-shortcuts-header" style="margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                <strong style="font-size: 11.5px; text-transform: uppercase; letter-spacing: .08em; color: var(--muted);">Member Quick-Fill Shortcuts</strong>
                <small class="cash-shortcuts-hint" style="color: var(--muted); font-size: 11.5px;">Click to auto-fill contributor</small>
            </div>
            <div class="cash-shortcuts-scroll" style="display: flex; gap: 8px; overflow-x: auto; -webkit-overflow-scrolling: touch; padding-bottom: 4px;">
                @foreach($members->take(12) as $m)
                    <button
                        type="button"
                        class="button button-ghost button-sm btn-member-shortcut"
                        data-id="{{ $m->id }}"
                        data-name="{{ $m->full_name }}"
                        data-account="{{ $shortcuts[$m->id]['account_type'] ?? '' }}"
                        data-amount="{{ $shortcuts[$m->id]['amount'] ?? '' }}"
                        style="font-size: 12px; padding: 4px 12px; border-radius: 99px; height: 32px; white-space: nowrap; flex-shrink: 0;"
                    >
                        {{ $m->full_name }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Search & Filtering Controls --}}
    <div class="admin-card cash-filter-card" style="background: var(--cream); border: 1px solid var(--line); border-radius: 16px; padding: 18px 20px; margin-bottom: 24px;">
        <form method="GET" action="{{ route('admin.cash-management') }}" class="cash-filter-form">
            <div class="cash-filter-main">
                <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--muted); margin-bottom: 4px;">Search Contributor</label>
                <input type="text" name="name" value="{{ $filters['name'] }}" placeholder="Search name..." class="form-input" style="height: 40px; font-size: 13.5px; padding: 8px 12px;">
            </div>

            <div class="cash-filter-grid">
                <div class="cash-filter-col">
                    <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--muted); margin-bottom: 4px;">Account Type</label>
                    <select name="account_type" class="form-input" style="height: 40px; font-size: 13.5px; padding: 8px 12px;">
                        <option value="">All Accounts</option>
                        @foreach($accountTypes as $type)
                            <option value="{{ $type }}" {{ $filters['account_type'] === $type ? 'selected' : '' }}>{{ $type }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="cash-filter-col">
                    <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--muted); margin-bottom: 4px;">Amount</label>
                    <input type="number" name="amount" value="{{ $filters['amount'] }}" placeholder="Exact amount..." class="form-input" style="background-color: var(--white, #ffffff); height: 40px; font-size: 13.5px; padding: 8px 12px; border-radius: 10px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);">
                </div>

                <div class="cash-filter-col">
                    <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--muted); margin-bottom: 4px;">Input Date</label>
                    <input type="date" name="date" max="{{ date('Y-m-d') }}" value="{{ $filters['date'] }}" class="form-input" style="height: 40px; font-size: 13.5px; padding: 8px 12px;">
                </div>

                <div class="cash-filter-col">
                    <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--muted); margin-bottom: 4px;">Sort By</label>
                    <select name="sort" class="form-input" style="height: 40px; font-size: 13.5px; padding: 8px 12px;">
                        <option value="date_desc" {{ ($filters['sort'] ?? 'date_desc') === 'date_desc' ? 'selected' : '' }}>Date (Newest)</option>
                        <option value="date_asc" {{ ($filters['sort'] ?? '') === 'date_asc' ? 'selected' : '' }}>Date (Oldest)</option>
                        <option value="amount_desc" {{ ($filters['sort'] ?? '') === 'amount_desc' ? 'selected' : '' }}>Amount (Highest)</option>
                        <option value="amount_asc" {{ ($filters['sort'] ?? '') === 'amount_asc' ? 'selected' : '' }}>Amount (Lowest)</option>
                        <option value="name_asc" {{ ($filters['sort'] ?? '') === 'name_asc' ? 'selected' : '' }}>Name (A - Z)</option>
                        <option value="name_desc" {{ ($filters['sort'] ?? '') === 'name_desc' ? 'selected' : '' }}>Name (Z - A)</option>
                    </select>
                </div>
            </div>

            <div class="cash-filter-actions">
                <div class="cash-filter-perpage">
                    <select name="per_page" class="form-input" style="height: 40px; font-size: 13px; padding: 8px 10px;" title="Items per page">
                        <option value="5" {{ $currentPerPage == 5 ? 'selected' : '' }}>5 / page</option>
                        <option value="10" {{ $currentPerPage == 10 ? 'selected' : '' }}>10 / page</option>
                        <option value="25" {{ $currentPerPage == 25 ? 'selected' : '' }}>25 / page</option>
                        <option value="50" {{ $currentPerPage == 50 ? 'selected' : '' }}>50 / page</option>
                    </select>
                </div>
                <button type="submit" class="button button-primary button-sm" style="height: 40px; padding: 0 16px; display: inline-flex; align-items: center; justify-content: center;">
                    Filter
                </button>
                <a href="{{ route('admin.cash-management') }}" class="button button-danger button-sm" style="height: 40px; padding: 0 16px; display: inline-flex; align-items: center; justify-content: center;">
                    Reset
                </a>
            </div>
        </form>
    </div>

    {{-- Transaction Ledger Table --}}
    <div class="admin-card">
        <div class="admin-card-header">
            <div>
                <h2>Transactions Ledger</h2>
                <small style="color: var(--muted); font-size: 13px;">Showing page {{ $transactions->currentPage() }} of {{ $transactions->lastPage() }} ({{ $transactions->total() }} total records)</small>
            </div>
        </div>

        @if($transactions->isEmpty())
            <div style="text-align: center; padding: 48px 24px; color: var(--muted);">
                <div style="font-size: 36px; margin-bottom: 8px;">💵</div>
                <h3>No transactions found</h3>
                <p>Record a new cash contribution below or adjust your filter query.</p>
            </div>
        @else
            {{-- Batch Actions Toolbar --}}
            <form id="form-batch-delete-cash" method="POST" action="{{ route('admin.cash.batch-delete') }}" style="display: flex; justify-content: space-between; align-items: center; background: var(--cream); border: 1px solid var(--line); border-radius: 10px; padding: 10px 16px; margin-bottom: 16px;">
                @csrf
                <div style="display: flex; align-items: center; gap: 10px;">
                    <span id="batch-selected-count-cash" style="font-weight: 700; font-size: 13px; color: var(--forest);">
                        0 transactions selected
                    </span>
                </div>
                <div>
                    <button type="button" class="button button-danger button-sm" id="btn-batch-delete-cash" disabled style="opacity: 0.5; height: 32px; font-size: 12px;">
                        Delete Selected
                    </button>
                </div>
            </form>

            <div class="admin-table-wrap">
                <table class="admin-table" id="admin-cash-table">
                    <thead>
                        <tr>
                            <th style="width: 44px; text-align: center;">
                                <input type="checkbox" id="check-select-all-cash" style="width: 17px; height: 17px; accent-color: var(--forest); cursor: pointer;" title="Select all on this page">
                            </th>
                            <th>Date & Time</th>
                            <th>Name</th>
                            <th>Contributor</th>
                            <th>Account / Type</th>
                            <th style="white-space: nowrap;">Amount</th>
                            <th style="white-space: nowrap;">Transfer Proof</th>
                            <th>Recorded By</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($transactions as $tx)
                            <tr id="tx-row-{{ $tx->id }}">
                                <td style="text-align: center;">
                                    <input type="checkbox" name="ids[]" value="{{ $tx->id }}" form="form-batch-delete-cash" class="cash-batch-checkbox" style="width: 17px; height: 17px; accent-color: var(--forest); cursor: pointer;">
                                </td>
                                <td>
                                    <span style="color: var(--muted); font-size: 13px;">
                                        {{ $tx->created_at->format('M j, Y H:i:s') }}
                                    </span>
                                </td>
                                <td>
                                    <strong style="color: var(--ink); font-size: 14px;">
                                        {{ $tx->record_name ?: '-' }}
                                    </strong>
                                </td>
                                <td>
                                    <strong style="color: var(--ink); font-size: 14.5px;">
                                        {{ $tx->member ? $tx->member->full_name : $tx->contributor_name }}
                                    </strong>
                                    @if($tx->member)
                                        <small style="display: block; color: var(--muted); font-size: 11px;">(Member Record #{{ $tx->member->id }})</small>
                                    @else
                                        <small style="display: block; color: var(--muted); font-size: 11px;">(Fellowship Guest)</small>
                                    @endif
                                </td>
                                <td>
                                    <span class="role-badge" style="background: var(--cream); color: var(--forest);">
                                        {{ $tx->account_type ?: 'Standard' }}
                                    </span>
                                </td>
                                <td style="white-space: nowrap;">
                                    <strong style="color: var(--forest); font-size: 14.5px; font-family: 'Manrope', sans-serif; white-space: nowrap;">
                                        Rp&nbsp;{{ number_format($tx->amount, 0, ',', '.') }}
                                    </strong>
                                </td>
                                <td style="white-space: nowrap;">
                                    @if($tx->proof_file_url)
                                        <button
                                            type="button"
                                            class="button button-ghost button-sm btn-open-proof"
                                            data-url="{{ $tx->proof_file_url }}"
                                            data-full-url="{{ $tx->proof_file_full_url ?: $tx->proof_file_url }}"
                                            data-download-url="{{ $tx->proof_download_url ?: ($tx->proof_file_full_url ?: $tx->proof_file_url) }}"
                                            data-contributor="{{ $tx->member ? $tx->member->full_name : $tx->contributor_name }}"
                                            data-amount="Rp&nbsp;{{ number_format($tx->amount, 0, ',', '.') }}"
                                            data-date="{{ $tx->created_at->format('M j, Y') }}"
                                            style="font-size: 12px; padding: 4px 10px; height: 30px; display: inline-flex; align-items: center; justify-content: center; white-space: nowrap;"
                                            title="View Transfer Proof (Full Resolution Available)"
                                        >
                                            View Proof
                                        </button>
                                    @else
                                        <span style="color: var(--muted); font-size: 12px; font-style: italic; white-space: nowrap;">No proof</span>
                                    @endif
                                </td>
                                <td>
                                    <small style="color: var(--muted); font-size: 12px;" @if($tx->audit_trail_text) title="{{ $tx->audit_trail_text }}" @endif>
                                        {{ $tx->last_action_by ?: ($tx->user->email ?? $tx->user->username ?? 'System') }}
                                    </small>
                                </td>
                                <td style="text-align: right;">
                                    <div class="admin-action-group" style="justify-content: flex-end; gap: 6px;">
                                        <button
                                            type="button"
                                            class="button button-ghost button-sm btn-edit-tx"
                                            data-id="{{ $tx->id }}"
                                            data-record-name="{{ $tx->record_name ?? '' }}"
                                            data-member-id="{{ $tx->member_id ?? '' }}"
                                            data-contributor="{{ $tx->contributor_name }}"
                                            data-account="{{ $tx->account_type }}"
                                            data-amount="{{ (float)$tx->amount }}"
                                            data-proof-url="{{ $tx->proof_file_url ?? '' }}"
                                            style="font-size: 12px; padding: 4px 8px; height: 30px;"
                                            title="Edit Transaction"
                                        >
                                            Edit
                                        </button>

                                        <form method="POST" action="{{ route('admin.cash.destroy', $tx->id) }}" style="display: inline; margin: 0;">
                                            @csrf
                                            @method('DELETE')
                                            <button
                                                type="submit"
                                                class="button button-danger button-sm"
                                                style="font-size: 12px; padding: 4px 8px; height: 30px;"
                                                data-admin-confirm="Are you sure you want to delete this cash transaction of Rp&nbsp;{{ number_format($tx->amount, 0, ',', '.') }} for {{ $tx->contributor_name }}? Associated proof media will be safely cleaned up."
                                                title="Delete Transaction"
                                            >
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($transactions->hasPages())
                <div style="margin-top: 20px;">
                    {{ $transactions->links() }}
                </div>
            @endif
        @endif
    </div>

    {{-- Proof Image Viewer Modal --}}
    <div id="modal-proof-viewer" class="admin-modal-backdrop modal-backdrop" style="display: none; position: fixed; inset: 0; background: rgba(18, 30, 23, 0.75); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); z-index: 9999; align-items: center; justify-content: center; padding: 20px; overscroll-behavior: contain;">
        <div class="admin-modal-card" style="background: var(--white); border-radius: 18px; max-width: 600px; width: 100%; box-shadow: var(--shadow-lg); overflow: hidden; border: 1px solid var(--line);">
            <div class="cash-modal-header" style="padding: 16px 20px; background: var(--cream); border-bottom: 1px solid var(--line); display: flex; align-items: center; justify-content: space-between;">
                <div>
                    <h3 id="proof-viewer-title" style="margin: 0; font-family: 'Manrope', sans-serif; font-size: 16px; font-weight: 800; color: var(--ink);">
                        Transfer Proof
                    </h3>
                    <small id="proof-viewer-sub" style="color: var(--muted); font-size: 12px;"></small>
                </div>
                <button type="button" class="icon-button btn-close-modal" data-target="modal-proof-viewer" aria-label="Close dialog" style="width: 34px; height: 34px; flex-shrink: 0;">
                    <x-icon name="x" />
                </button>
            </div>
            <div style="padding: 20px; text-align: center; background: #000; min-height: 250px; display: flex; align-items: center; justify-content: center;">
                <a id="proof-viewer-img-link" href="" target="_blank" rel="noopener noreferrer" title="Click to open full size photo in new tab" style="display: inline-block;">
                    <img id="proof-viewer-img" src="" alt="Transfer Proof" style="max-width: 100%; max-height: 70vh; object-fit: contain; border-radius: 8px; cursor: pointer;">
                </a>
            </div>
            <div class="modal-proof-footer" style="padding: 14px 20px; background: var(--paper); border-top: 1px solid var(--line); display: flex; justify-content: flex-start; align-items: center; gap: 8px; flex-wrap: wrap;">
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <a id="proof-viewer-link" href="" target="_blank" rel="noopener noreferrer" class="button button-ghost button-sm" style="font-size: 12px;">
                        Open Full Size (New Tab) ↗
                    </a>
                    <a id="proof-viewer-download" href="" class="button button-ghost button-sm" style="font-size: 12px;">
                        Download Full Size Nota 📥
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: Record New Transaction --}}
    <div id="modal-record-tx" class="admin-modal-backdrop modal-backdrop" style="display: none; position: fixed; inset: 0; background: rgba(18, 30, 23, 0.75); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); z-index: 9999; align-items: center; justify-content: center; padding: 20px; overscroll-behavior: contain;">
        <div class="admin-modal-card" style="background: var(--white); border-radius: 18px; max-width: 580px; width: 100%; max-height: calc(100vh - 40px); display: flex; flex-direction: column; box-shadow: var(--shadow-lg); overflow: hidden; border: 1px solid var(--line);">
            <div class="cash-modal-header" style="padding: 18px 24px; background: var(--cream); border-bottom: 1px solid var(--line); display: flex; align-items: center; justify-content: space-between; flex-shrink: 0;">
                <div>
                    <h3 style="margin: 0; font-family: 'Manrope', sans-serif; font-size: 18px; font-weight: 800; color: var(--ink);">
                        Record New Contribution
                    </h3>
                    <small style="color: var(--muted); font-size: 12.5px; display: block; margin-top: 2px;">File an official cash transfer or cash deposit into fellowship records.</small>
                </div>
                <button type="button" class="icon-button btn-close-modal" data-target="modal-record-tx" aria-label="Close dialog" style="width: 34px; height: 34px; flex-shrink: 0;">
                    <x-icon name="x" />
                </button>
            </div>

            <form method="POST" action="{{ route('admin.cash.store') }}" enctype="multipart/form-data" id="form-record-tx" novalidate style="display: flex; flex-direction: column; overflow: hidden; margin: 0; flex: 1; min-height: 0;">
                @csrf
                <div class="cash-modal-body" style="padding: 20px 24px; overflow-y: auto; flex: 1; min-height: 0; display: flex; flex-direction: column; gap: 14px;">
                    {{-- Associated Member --}}
                    <div class="form-group">
                        <label class="form-label" for="record-member-id">Associated Member *</label>
                        <select name="member_id" id="record-member-id" class="form-input @error('member_id') input-invalid @enderror" data-searchable="true" data-search-placeholder="Search member name..." data-empty-text="No matching member found.">
                            <option value="">-- Choose Member --</option>
                            @foreach($members as $m)
                                <option
                                    value="{{ $m->id }}"
                                    {{ old('member_id') == $m->id ? 'selected' : '' }}
                                    data-name="{{ $m->full_name }}"
                                    data-account="{{ $shortcuts[$m->id]['account_type'] ?? '' }}"
                                    data-amount="{{ $shortcuts[$m->id]['amount'] ?? '' }}"
                                >
                                    {{ $m->full_name }}
                                </option>
                            @endforeach
                        </select>
                        @error('member_id')
                            <div class="form-field-error" data-for="record-member-id">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Record Name --}}
                    <div class="form-group">
                        <label class="form-label" for="record-name">Record Name</label>
                        <input
                            type="text"
                            id="record-name"
                            name="record_name"
                            class="form-input @error('record_name') input-invalid @enderror"
                            value="{{ old('record_name') }}"
                            placeholder="e.g. tabungan oktober_mega"
                        >
                        @error('record_name')
                            <div class="form-field-error" data-for="record-name">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Account Type --}}
                    <div class="form-group">
                        <label class="form-label" for="record-account-type">Source Bank / Account Type *</label>
                        <input
                            type="text"
                            id="record-account-type"
                            name="account_type"
                            class="form-input @error('account_type') input-invalid @enderror"
                            value="{{ old('account_type') }}"
                            placeholder="e.g. BCA, Mandiri, Cash"
                        >
                        @error('account_type')
                            <div class="form-field-error" data-for="record-account-type">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Transfer Amount --}}
                    <div class="form-group">
                        <label class="form-label" for="record-amount">Transfer Amount (IDR) *</label>
                        <input
                            type="number"
                            id="record-amount"
                            name="amount"
                            class="form-input @error('amount') input-invalid @enderror"
                            value="{{ old('amount') }}"
                            step="1000"
                            placeholder="e.g. 50000"
                        >
                        @error('amount')
                            <div class="form-field-error" data-for="record-amount">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Proof Image File --}}
                    <div class="form-group">
                        <label class="form-label" for="record-proof">Transfer Proof Image *</label>
                        <input
                            type="file"
                            id="record-proof"
                            name="proof"
                            class="form-input @error('proof') input-invalid @enderror"
                            accept="image/jpeg,image/png,image/jpg,image/webp,image/gif,image/heic,image/heif,.heic,.heif"
                        >
                        @error('proof')
                            <div class="form-field-error" data-for="record-proof">{{ $message }}</div>
                        @enderror
                        <small style="color: var(--muted); font-size: 11px;">Image only (JPG, PNG, WEBP, HEIC, max 5MB). PDF/documents rejected.</small>
                    </div>

                    {{-- System Input Time --}}
                    <div class="form-group">
                        <label class="form-label">System Input Time</label>
                        <div style="padding: 10px 14px; background: var(--paper); border: 1px dashed var(--line); border-radius: 10px; font-size: 12.5px; color: var(--muted);">
                            Auto-recorded on server submission (Asia/Jakarta)
                        </div>
                    </div>
                </div>

                {{-- Modal Footer --}}
                <div class="cash-modal-footer" style="padding: 14px 24px; background: var(--paper); border-top: 1px solid var(--line); display: flex; justify-content: flex-end; align-items: center; gap: 12px; flex-shrink: 0;">
                    <button type="reset" class="button button-danger button-sm">
                        Reset Form
                    </button>
                    <button type="submit" class="button button-primary button-sm" style="min-width: 160px;">
                        Submit Transaction
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Edit Transaction Modal --}}
    <div id="modal-edit-tx" class="admin-modal-backdrop modal-backdrop" style="display: none; position: fixed; inset: 0; background: rgba(18, 30, 23, 0.75); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); z-index: 9999; align-items: center; justify-content: center; padding: 20px; overscroll-behavior: contain;">
        <div class="admin-modal-card" style="background: var(--white); border-radius: 18px; max-width: 540px; width: 100%; max-height: calc(100vh - 40px); display: flex; flex-direction: column; box-shadow: var(--shadow-lg); overflow: hidden; border: 1px solid var(--line);">
            <div class="cash-modal-header" style="padding: 18px 24px; background: var(--cream); border-bottom: 1px solid var(--line); display: flex; align-items: center; justify-content: space-between; flex-shrink: 0;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <span style="font-size: 20px;">✏️</span>
                    <h3 style="margin: 0; font-family: 'Manrope', sans-serif; font-size: 18px; font-weight: 800; color: var(--ink);">
                        Edit Cash Transaction
                    </h3>
                </div>
                <button type="button" class="icon-button btn-close-modal" data-target="modal-edit-tx" aria-label="Close dialog" style="width: 34px; height: 34px; flex-shrink: 0;">
                    <x-icon name="x" />
                </button>
            </div>
            <form id="form-edit-tx" method="POST" action="" enctype="multipart/form-data" novalidate style="display: flex; flex-direction: column; overflow: hidden; margin: 0; flex: 1; min-height: 0;">
                @csrf
                @method('PUT')
                <div class="cash-modal-body" style="padding: 20px 24px; overflow-y: auto; flex: 1; min-height: 0; display: flex; flex-direction: column; gap: 14px;">
                    <div class="form-group">
                        <label class="form-label" for="edit-tx-member">Associated Member</label>
                        <select name="member_id" id="edit-tx-member" class="form-input" data-searchable="true" data-search-placeholder="Search member name..." data-empty-text="No matching member found.">
                            <option value="">-- Non-Member / Custom Contributor --</option>
                            @foreach($members as $m)
                                <option value="{{ $m->id }}">{{ $m->full_name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="edit-tx-contributor">Contributor Name</label>
                        <input type="text" id="edit-tx-contributor" name="contributor_name" class="form-input" placeholder="Contributor Name">
                        <small style="color: var(--muted); font-size: 11px;">Automatically syncs with selected member, or can be custom.</small>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="edit-tx-record-name">Record Name</label>
                        <input type="text" id="edit-tx-record-name" name="record_name" class="form-input" placeholder="e.g. tabungan oktober_mega">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="edit-tx-account">Source Bank / Account Type *</label>
                        <input type="text" id="edit-tx-account" name="account_type" class="form-input" placeholder="e.g. BCA, Mandiri, Cash">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="edit-tx-amount">Amount (IDR) *</label>
                        <input type="number" id="edit-tx-amount" name="amount" class="form-input" step="1000" placeholder="e.g. 50000">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="edit-tx-proof">Replacement Proof Image (Optional)</label>
                        <input type="file" id="edit-tx-proof" name="proof" class="form-input" accept="image/jpeg,image/png,image/jpg,image/webp,image/gif,image/heic,image/heif,.heic,.heif">
                        <small style="color: var(--muted); font-size: 11px;">Upload only if replacing existing proof. Old proof will be safely cleaned up.</small>
                    </div>
                </div>

                <div class="cash-modal-footer" style="padding: 14px 24px; background: var(--paper); border-top: 1px solid var(--line); display: flex; justify-content: flex-end; align-items: center; gap: 10px; flex-shrink: 0;">
                    <button type="submit" class="button button-primary button-sm" style="min-width: 120px;">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalRecordTx = document.getElementById('modal-record-tx');
    const recordButtons = document.querySelectorAll('#btn-open-record-tx, .btn-quick-record-tx');

    function openModal(modalEl) {
        if (!modalEl) return;
        modalEl.style.display = 'flex';
        document.body.classList.add('modal-open');
        document.body.style.overflow = 'hidden';
    }

    function closeModal(modalEl) {
        if (!modalEl) return;
        modalEl.querySelectorAll('.byc-custom-select-wrap.is-open').forEach(w => {
            if (typeof w._bycClose === 'function') {
                w._bycClose();
            } else {
                w.classList.remove('is-open');
            }
        });
        modalEl.style.display = 'none';
        const anyOpen = document.querySelectorAll('.admin-modal-backdrop[style*="display: flex"], .admin-modal-backdrop[style*="display: grid"], .modal-backdrop[style*="display: flex"], .modal-backdrop[style*="display: grid"], .modal-backdrop[style*="display: block"]');
        if (anyOpen.length === 0) {
            document.body.classList.remove('modal-open');
            document.body.style.overflow = '';
        }
    }

    if (modalRecordTx) {
        recordButtons.forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                if (formRecordTx && typeof formRecordTx.resetSubmitBtn === 'function') {
                    formRecordTx.resetSubmitBtn();
                }
                openModal(modalRecordTx);
            });
        });
    }

    // Custom Form Validation & BYC Growth Error Presentation
    function setFieldError(field, message) {
        if (!field) return;
        clearFieldError(field);
        field.classList.add('input-invalid');
        const errorEl = document.createElement('div');
        errorEl.className = 'form-field-error';
        const fieldId = field.id || field.name;
        if (fieldId) {
            errorEl.setAttribute('data-for', fieldId);
        }
        errorEl.textContent = message;
        const customWrap = field.closest('.byc-custom-select-wrap');
        (customWrap || field).insertAdjacentElement('afterend', errorEl);
    }

    function clearFieldError(field) {
        if (!field) return;
        field.classList.remove('input-invalid');
        const fieldId = field.id || field.name;
        const parent = field.closest('.form-group') || field.parentElement;
        if (parent) {
            parent.querySelectorAll(`.form-field-error[data-for="${fieldId}"]`).forEach(el => el.remove());
        }
        if (field.nextElementSibling && field.nextElementSibling.classList.contains('form-field-error')) {
            field.nextElementSibling.remove();
        }
    }

    function clearAllErrors(form) {
        if (!form) return;
        form.querySelectorAll('.input-invalid').forEach(el => el.classList.remove('input-invalid'));
        form.querySelectorAll('.form-field-error').forEach(el => el.remove());
    }

    const formRecordTx = document.getElementById('form-record-tx');
    if (formRecordTx) {
        let isRecordSubmitting = false;
        const submitRecordBtn = formRecordTx.querySelector('button[type="submit"]');
        const recMember = document.getElementById('record-member-id');
        const recName = document.getElementById('record-name');
        const recAccount = document.getElementById('record-account-type');
        const recAmount = document.getElementById('record-amount');
        const recProof = document.getElementById('record-proof');

        function resetRecordSubmitBtn() {
            isRecordSubmitting = false;
            if (submitRecordBtn) {
                submitRecordBtn.disabled = false;
                submitRecordBtn.style.opacity = '';
                submitRecordBtn.style.pointerEvents = '';
                submitRecordBtn.textContent = 'Submit Transaction';
            }
        }
        formRecordTx.resetSubmitBtn = resetRecordSubmitBtn;

        [recMember, recName, recAccount, recAmount, recProof].forEach(input => {
            if (!input) return;
            input.addEventListener('input', () => clearFieldError(input));
            input.addEventListener('change', () => clearFieldError(input));
        });

        formRecordTx.addEventListener('reset', () => {
            resetRecordSubmitBtn();
            clearAllErrors(formRecordTx);
        });

        formRecordTx.addEventListener('submit', function (e) {
            if (isRecordSubmitting) {
                e.preventDefault();
                return false;
            }

            clearAllErrors(formRecordTx);
            let hasError = false;

            if (!recMember || !recMember.value || !recMember.value.trim()) {
                setFieldError(recMember, 'Please select a member.');
                hasError = true;
            }

            if (!recAccount || !recAccount.value || !recAccount.value.trim()) {
                setFieldError(recAccount, 'Please enter the account type.');
                hasError = true;
            }

            if (!recAmount || !recAmount.value || !recAmount.value.trim()) {
                setFieldError(recAmount, 'Please enter the amount.');
                hasError = true;
            } else {
                const num = parseFloat(recAmount.value);
                if (isNaN(num) || num <= 0) {
                    setFieldError(recAmount, 'Please enter a valid amount.');
                    hasError = true;
                }
            }

            if (!recProof || !recProof.files || recProof.files.length === 0) {
                setFieldError(recProof, 'Please upload a proof image.');
                hasError = true;
            } else {
                const file = recProof.files[0];
                const ext = file.name.split('.').pop().toLowerCase();
                const allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'];
                if (!allowedExts.includes(ext) || (file.type && !file.type.startsWith('image/') && file.type !== 'application/octet-stream' && file.type !== '')) {
                    setFieldError(recProof, 'This file type is not supported.');
                    hasError = true;
                } else if (file.size > 5 * 1024 * 1024) {
                    setFieldError(recProof, 'File size must not exceed 5MB.');
                    hasError = true;
                }
            }

            if (hasError) {
                e.preventDefault();
                const firstInvalid = formRecordTx.querySelector('.input-invalid');
                if (firstInvalid) {
                    firstInvalid.focus();
                }
                return false;
            }

            // Immediately lock button to prevent double-click / multiple submissions
            isRecordSubmitting = true;
            if (submitRecordBtn) {
                submitRecordBtn.disabled = true;
                submitRecordBtn.style.opacity = '0.7';
                submitRecordBtn.style.pointerEvents = 'none';
                submitRecordBtn.textContent = 'Submitting...';
            }
        });
    }

    const formEditTx = document.getElementById('form-edit-tx');
    if (formEditTx) {
        let isEditSubmitting = false;
        const submitEditBtn = formEditTx.querySelector('button[type="submit"]');
        const editName = document.getElementById('edit-tx-record-name');
        const editAccount = document.getElementById('edit-tx-account');
        const editAmount = document.getElementById('edit-tx-amount');
        const editProof = document.getElementById('edit-tx-proof');

        function resetEditSubmitBtn() {
            isEditSubmitting = false;
            if (submitEditBtn) {
                submitEditBtn.disabled = false;
                submitEditBtn.style.opacity = '';
                submitEditBtn.style.pointerEvents = '';
                submitEditBtn.textContent = 'Save Changes';
            }
        }
        formEditTx.resetSubmitBtn = resetEditSubmitBtn;

        [editName, editAccount, editAmount, editProof].forEach(input => {
            if (!input) return;
            input.addEventListener('input', () => clearFieldError(input));
            input.addEventListener('change', () => clearFieldError(input));
        });

        formEditTx.addEventListener('submit', function (e) {
            if (isEditSubmitting) {
                e.preventDefault();
                return false;
            }

            clearAllErrors(formEditTx);
            let hasError = false;

            if (!editAccount || !editAccount.value || !editAccount.value.trim()) {
                setFieldError(editAccount, 'Please enter the account type.');
                hasError = true;
            }

            if (!editAmount || !editAmount.value || !editAmount.value.trim()) {
                setFieldError(editAmount, 'Please enter the amount.');
                hasError = true;
            } else {
                const num = parseFloat(editAmount.value);
                if (isNaN(num) || num <= 0) {
                    setFieldError(editAmount, 'Please enter a valid amount.');
                    hasError = true;
                }
            }

            if (editProof && editProof.files && editProof.files.length > 0) {
                const file = editProof.files[0];
                const ext = file.name.split('.').pop().toLowerCase();
                const allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'];
                if (!allowedExts.includes(ext) || (file.type && !file.type.startsWith('image/') && file.type !== 'application/octet-stream' && file.type !== '')) {
                    setFieldError(editProof, 'This file type is not supported.');
                    hasError = true;
                } else if (file.size > 5 * 1024 * 1024) {
                    setFieldError(editProof, 'File size must not exceed 5MB.');
                    hasError = true;
                }
            }

            if (hasError) {
                e.preventDefault();
                const firstInvalid = formEditTx.querySelector('.input-invalid');
                if (firstInvalid) {
                    firstInvalid.focus();
                }
                return false;
            }

            isEditSubmitting = true;
            if (submitEditBtn) {
                submitEditBtn.disabled = true;
                submitEditBtn.style.opacity = '0.7';
                submitEditBtn.style.pointerEvents = 'none';
                submitEditBtn.textContent = 'Saving...';
            }
        });
    }

    @if($errors->hasAny(['member_id', 'record_name', 'account_type', 'amount', 'proof']))
        if (modalRecordTx) {
            openModal(modalRecordTx);
        }
    @endif

    // Member dropdown change listener for auto-fill in Record Form
    const memberSelect = document.getElementById('record-member-id');
    const accountInput = document.getElementById('record-account-type');
    const amountInput = document.getElementById('record-amount');

    if (memberSelect) {
        memberSelect.addEventListener('change', function () {
            clearFieldError(memberSelect);
            const selected = this.options[this.selectedIndex];
            if (selected && selected.value) {
                const acc = selected.getAttribute('data-account');
                const amt = selected.getAttribute('data-amount');
                if (acc && accountInput && !accountInput.value) {
                    accountInput.value = acc;
                    clearFieldError(accountInput);
                }
                if (amt && amountInput && !amountInput.value) {
                    amountInput.value = amt;
                    clearFieldError(amountInput);
                }
            }
        });
    }

    // Member Shortcut Buttons
    document.querySelectorAll('.btn-member-shortcut').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const memberId = this.dataset.id;
            const account = this.dataset.account;
            const amount = this.dataset.amount;

            if (memberSelect) {
                memberSelect.value = memberId;
                memberSelect.dispatchEvent(new Event('themed-select:sync'));
                clearFieldError(memberSelect);
            }
            if (accountInput && account) {
                accountInput.value = account;
                clearFieldError(accountInput);
            }
            if (amountInput && amount) {
                amountInput.value = amount;
                clearFieldError(amountInput);
            }

            if (modalRecordTx) {
                openModal(modalRecordTx);
            }
        });
    });

    // Proof Modal Viewer
    document.querySelectorAll('.btn-open-proof').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const url = this.dataset.url;
            const fullUrl = this.dataset.fullUrl || url;
            const downloadUrl = this.dataset.downloadUrl || fullUrl;
            const contributor = this.dataset.contributor;
            const amount = this.dataset.amount;
            const date = this.dataset.date;

            document.getElementById('proof-viewer-title').textContent = 'Proof: ' + contributor + ' (' + amount + ')';
            document.getElementById('proof-viewer-sub').textContent = 'Transferred on ' + date;
            document.getElementById('proof-viewer-img').src = url;
            document.getElementById('proof-viewer-img-link').href = fullUrl;
            document.getElementById('proof-viewer-link').href = fullUrl;
            const downloadLink = document.getElementById('proof-viewer-download');
            if (downloadLink) downloadLink.href = downloadUrl;

            const modal = document.getElementById('modal-proof-viewer');
            openModal(modal);
        });
    });

    // Edit Transaction Modal
    document.querySelectorAll('.btn-edit-tx').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const id = this.dataset.id;
            const memberId = this.dataset.memberId;
            const contributor = this.dataset.contributor;
            const recordName = this.dataset.recordName;
            const account = this.dataset.account;
            const amount = this.dataset.amount;

            const form = document.getElementById('form-edit-tx');
            clearAllErrors(form);
            if (form && typeof form.resetSubmitBtn === 'function') {
                form.resetSubmitBtn();
            }
            form.action = '/admin/cash-management/' + id;

            const editMemberEl = document.getElementById('edit-tx-member');
            if (editMemberEl) {
                editMemberEl.value = memberId || '';
                editMemberEl.dispatchEvent(new Event('themed-select:sync'));
            }
            document.getElementById('edit-tx-contributor').value = contributor || '';
            document.getElementById('edit-tx-record-name').value = recordName || '';
            document.getElementById('edit-tx-account').value = account || '';
            document.getElementById('edit-tx-amount').value = amount || '';

            const modal = document.getElementById('modal-edit-tx');
            openModal(modal);
        });
    });

    // Edit Modal Member sync
    const editMemberSelect = document.getElementById('edit-tx-member');
    if (editMemberSelect) {
        editMemberSelect.addEventListener('change', function () {
            const selected = this.options[this.selectedIndex];
            if (selected && selected.value) {
                document.getElementById('edit-tx-contributor').value = selected.textContent.trim();
            }
        });
    }

    // Close Modals
    document.querySelectorAll('.btn-close-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = this.dataset.target;
            if (targetId) {
                closeModal(document.getElementById(targetId));
            }
        });
    });

    // Close on Escape key
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.admin-modal-backdrop').forEach(function (modal) {
                if (modal.style.display !== 'none') {
                    closeModal(modal);
                }
            });
        }
    });

    // Batch Selection & Deletion
    const selectAllCheckbox = document.getElementById('check-select-all-cash');
    const batchCheckboxes = document.querySelectorAll('.cash-batch-checkbox');
    const batchCountSpan = document.getElementById('batch-selected-count-cash');
    const btnBatchDelete = document.getElementById('btn-batch-delete-cash');
    const batchForm = document.getElementById('form-batch-delete-cash');

    function updateBatchDeleteState() {
        const checkedBoxes = document.querySelectorAll('.cash-batch-checkbox:checked');
        const count = checkedBoxes.length;

        if (batchCountSpan) {
            batchCountSpan.textContent = `${count} transaction${count === 1 ? '' : 's'} selected`;
        }

        if (btnBatchDelete) {
            if (count > 0) {
                btnBatchDelete.disabled = false;
                btnBatchDelete.style.opacity = '1';
                btnBatchDelete.style.cursor = 'pointer';
            } else {
                btnBatchDelete.disabled = true;
                btnBatchDelete.style.opacity = '0.5';
                btnBatchDelete.style.cursor = 'not-allowed';
            }
        }

        if (selectAllCheckbox && batchCheckboxes.length > 0) {
            selectAllCheckbox.checked = (count === batchCheckboxes.length);
            selectAllCheckbox.indeterminate = (count > 0 && count < batchCheckboxes.length);
        }
    }

    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function () {
            batchCheckboxes.forEach(cb => {
                cb.checked = selectAllCheckbox.checked;
            });
            updateBatchDeleteState();
        });
    }

    batchCheckboxes.forEach(cb => {
        cb.addEventListener('change', updateBatchDeleteState);
    });

    if (btnBatchDelete && batchForm) {
        btnBatchDelete.addEventListener('click', function () {
            const count = document.querySelectorAll('.cash-batch-checkbox:checked').length;
            if (count === 0) return;

            if (typeof window.openAdminConfirm === 'function') {
                window.openAdminConfirm({
                    title: 'Delete Selected Cash Transactions',
                    message: `Are you sure you want to delete ${count} selected transaction${count === 1 ? '' : 's'}? All associated proof media files will be permanently removed.`,
                    confirmText: 'Yes, Delete Selected',
                    buttonClass: 'button-danger',
                    onConfirm: function () {
                        batchForm.submit();
                    }
                });
            } else {
                if (confirm(`Are you sure you want to delete ${count} selected transaction(s)?`)) {
                    batchForm.submit();
                }
            }
        });
    }
});
</script>
@endpush
