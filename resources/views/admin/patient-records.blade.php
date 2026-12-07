@extends('admin.layout')

@section('title', 'Patient Records (Master Sheet)')

@section('content')
<style>
    .pr-readonly-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 11px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 700;
        background: rgba(159, 101, 44, 0.12);
        color: #7A5530;
        border: 1px solid rgba(159, 101, 44, 0.28);
    }
    .pr-matrix-wrap {
        overflow-x: auto;
        overflow-y: auto;
        max-height: 68vh;
        border: 1px solid #DFD7CD;
        border-radius: 10px;
        background: #fff;
        max-width: 100%;
    }
    .pr-matrix-table {
        border-collapse: separate;
        border-spacing: 0;
        width: max-content;
        min-width: 100%;
        font-size: 12px;
    }
    .pr-matrix-table th,
    .pr-matrix-table td {
        border-right: 1px solid #E2DBD2;
        border-bottom: 1px solid #E2DBD2;
        padding: 6px 9px;
        text-align: left;
        white-space: nowrap;
        vertical-align: middle;
    }
    .pr-matrix-table thead tr.pr-group-row th {
        position: sticky;
        top: 0;
        z-index: 4;
        background: #EAE0D4;
        color: #3D342C;
        font-size: 10.5px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        text-align: center;
        border-bottom: 1px solid #D1C7BA;
    }
    .pr-matrix-table thead tr.pr-col-row th {
        position: sticky;
        top: 27px;
        z-index: 4;
        background: #F5EFE8;
        color: #2D2620;
        font-weight: 700;
        font-size: 11.5px;
        border-bottom: 2px solid #D1C7BA;
    }
    .pr-matrix-table .pr-sticky-col {
        position: sticky;
        left: 0;
        z-index: 3;
        background: #FAF7F3;
        font-weight: 700;
        min-width: 185px;
        border-right: 2px solid #C8BEB2;
    }
    .pr-matrix-table thead tr.pr-group-row th.pr-sticky-col {
        z-index: 6;
        background: #E2D5C5;
    }
    .pr-matrix-table thead tr.pr-group-row th.pr-patient-name-th {
        text-align: center;
        vertical-align: middle;
        font-size: 12px;
        text-transform: none;
        letter-spacing: 0;
        color: #2D2620;
        border-bottom: 2px solid #D1C7BA;
    }
    .pr-matrix-table thead tr.pr-col-row th.pr-sticky-col {
        z-index: 6;
        background: #EDE3D6;
    }
    .pr-matrix-table tbody tr:hover td {
        background: #FBF9F5;
    }
    .pr-matrix-table tbody tr:hover td.pr-sticky-col {
        background: #F4EDE4;
    }
    .pr-cell-empty {
        color: #B6AEA4;
    }
    .pr-cell-clip {
        max-width: 240px;
        overflow: hidden;
        text-overflow: ellipsis;
    }
</style>

<div class="admin-page-head" style="display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 16px;">
    <div>
        <div style="margin-bottom: 8px;">
            <span class="pr-readonly-badge">
                <i class="bx bx-lock-alt"></i> View-Only Master Records · Cannot Be Edited
            </span>
        </div>
        <h1>Patient <em>records sheet.</em></h1>
        <p>Read-only master sheet displaying all {{ $stats['column_count'] }} columns related to services and transactions.</p>
    </div>
    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        <a href="{{ route('admin.patient-records.export', request()->query()) }}" class="button button-teal">
            <i class="bx bx-download"></i> Export CSV (Excel)
        </a>
    </div>
</div>

<!-- Summary KPIs -->
<div class="kpi-grid-5" style="margin-bottom: 22px;">
    <div class="kpi-card-custom kpi-appointments">
        <div class="kpi-header"><span>Total Visit Rows</span><i class="bx bx-spreadsheet"></i></div>
        <div class="kpi-value">{{ $stats['total_visits'] }}</div>
        <div class="kpi-sub">Master consultation entries</div>
    </div>
    <div class="kpi-card-custom kpi-lab">
        <div class="kpi-header"><span>Completed Visits</span><i class="bx bx-check-circle" style="color: var(--moa-teal);"></i></div>
        <div class="kpi-value">{{ $stats['completed_visits'] }}</div>
        <div class="kpi-sub">Synced with EHR &amp; Rx</div>
    </div>
    <div class="kpi-card-custom">
        <div class="kpi-header"><span>Intake Only</span><i class="bx bx-time-five" style="color: var(--moa-bronze);"></i></div>
        <div class="kpi-value">{{ $stats['intake_visits'] }}</div>
        <div class="kpi-sub">Awaiting optometrist sign-off</div>
    </div>
    <div class="kpi-card-custom">
        <div class="kpi-header"><span>Columns Displayed</span><i class="bx bx-columns" style="color: #3D342C;"></i></div>
        <div class="kpi-value">{{ $stats['column_count'] }}</div>
        <div class="kpi-sub">Read-only Excel layout</div>
    </div>
</div>

<section class="admin-panel" style="margin-top: 0;">
    <!-- Read-Only Search & Filter Bar -->
    <form method="GET" action="{{ route('admin.patient-records.index') }}" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 10px; align-items: flex-end; margin-bottom: 18px;">
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Search Patient / Record No.
            <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Name, CF-2026-..., phone, email" style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Consultation Status
            <select name="status" style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                <option value="">All Statuses</option>
                <option value="completed" @selected($filters['status'] === 'completed')>Completed</option>
                <option value="intake" @selected($filters['status'] === 'intake')>Intake</option>
            </select>
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Patient Type
            <select name="patient_type" style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                <option value="">Old &amp; New</option>
                <option value="new" @selected($filters['patient_type'] === 'new')>New</option>
                <option value="old" @selected($filters['patient_type'] === 'old')>Old (Returning)</option>
            </select>
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            From Date
            <input type="date" name="from_date" value="{{ $filters['from_date'] }}" style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            To Date
            <input type="date" name="to_date" value="{{ $filters['to_date'] }}" style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
        </label>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="button button-teal" style="padding: 9px 16px;">Filter</button>
            @if(array_filter($filters) !== [])
                <a href="{{ route('admin.patient-records.index') }}" class="button button-quiet" style="padding: 9px 14px;">Reset</a>
            @endif
        </div>
    </form>

    <div style="font-size: 12px; color: var(--moa-slate); margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
        <span>Showing {{ $consultations->count() }} of {{ $consultations->total() }} consultation visit row(s). Scroll horizontally to inspect all {{ $stats['column_count'] }} columns.</span>
    </div>

    <div class="pr-matrix-wrap">
        <table class="pr-matrix-table">
            <thead>
                <tr class="pr-group-row">
                    @foreach($columnGroups as $groupIndex => $group)
                        @if($groupIndex === 0)
                            <th class="pr-sticky-col pr-patient-name-th" rowspan="2" title="{{ $columns[0]['label'] }}">{{ $columns[0]['label'] }}</th>
                            @if($group['span'] > 1)
                                <th colspan="{{ $group['span'] - 1 }}">{{ $group['group'] }}</th>
                            @endif
                        @else
                            <th colspan="{{ $group['span'] }}">{{ $group['group'] }}</th>
                        @endif
                    @endforeach
                </tr>
                <tr class="pr-col-row">
                    @foreach($columns as $colIndex => $col)
                        @continue($colIndex === 0)
                        <th title="{{ $col['label'] }}">
                            {{ $col['label'] }}
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                <tr>
                    @foreach($columns as $colIndex => $col)
                        @php($cellValue = $row[$col['key']] ?? '')
                        <td class="{{ $colIndex === 0 ? 'pr-sticky-col' : 'pr-cell-clip' }}" title="{{ $cellValue }}">
                            @if($col['key'] === 'gcash_ref_no' && !empty($row['_gcash_receipts']))
                                <span>{{ $cellValue !== '' ? $cellValue : '—' }}</span>
                                @foreach($row['_gcash_receipts'] as $rcpt)
                                    <button type="button" onclick="openGcashReceiptModal('{{ $rcpt['url'] }}', '{{ addslashes($rcpt['invoice_number']) }}', '{{ addslashes($rcpt['ref']) }}')" style="margin-left: 6px; background: #EFF6FF; border: 1px solid #93C5FD; border-radius: 5px; padding: 2px 7px; font-size: 11px; font-weight: 600; color: #1E40AF; cursor: pointer;">
                                        <i class="bx bx-image"></i> View Receipt
                                    </button>
                                @endforeach
                            @elseif($cellValue === '')
                                <span class="pr-cell-empty">—</span>
                            @else
                                {{ $cellValue }}
                            @endif
                        </td>
                    @endforeach
                </tr>
                @empty
                <tr>
                    <td colspan="{{ count($columns) }}" style="padding: 24px; text-align: center; color: var(--moa-slate);">
                        No consultation visit records matched your filters.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top: 16px;">
        {{ $consultations->links() }}
    </div>
</section>
@endsection

@include('partials.gcash-receipt-modal')
