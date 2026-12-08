<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Supplier Lens &amp; Frame Request</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #1f2937; background-color: #f8fafc; margin: 0; padding: 24px;">
    <div style="max-width: 640px; margin: 0 auto; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden;">
        <div style="background: #031273; color: #ffffff; padding: 20px 24px;">
            <div style="font-size: 11px; letter-spacing: 0.8px; text-transform: uppercase; opacity: 0.85;">M.O.A Optical Clinic · Specialty Order Request</div>
            <h1 style="margin: 6px 0 0; font-size: 20px; font-weight: 700;">Lab / Supplier Request #{{ $labOrder->order_number }}</h1>
        </div>

        <div style="padding: 24px;">
            <p style="margin-top: 0; font-size: 14px; line-height: 1.55;">
                Hello <strong>{{ $labOrder->supplier?->contact_person ?: $labOrder->lab_vendor }}</strong>,
            </p>
            <p style="font-size: 14px; line-height: 1.55;">
                Please process the following custom prescription lens fabrication request. Our clinic is dispatching the selected frame from our inventory for custom lens fitting.
            </p>

            <table style="width: 100%; border-collapse: collapse; margin: 16px 0; font-size: 13px;">
                <tr>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb; background: #f9fafb; font-weight: 600; width: 38%;">Order Number</td>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb;">{{ $labOrder->order_number }}</td>
                </tr>
                <tr>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb; background: #f9fafb; font-weight: 600;">Ordering Optometrist</td>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb;">{{ $labOrder->optician?->name ?? 'M.O.A Clinic Optometrist' }}</td>
                </tr>
                <tr>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb; background: #f9fafb; font-weight: 600;">Patient Reference</td>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb;">{{ $labOrder->patient?->name ?? 'Clinic Patient' }}</td>
                </tr>
                <tr>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb; background: #f9fafb; font-weight: 600;">Target Ready Date</td>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb;">{{ $labOrder->estimated_completion_date?->format('M d, Y') ?? 'As scheduled' }}</td>
                </tr>
                <tr>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb; background: #f9fafb; font-weight: 600;">Frame Sent for Fitting</td>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb;">
                        @if($labOrder->frame)
                            <strong>{{ $labOrder->frame->brand }} {{ $labOrder->frame->model_name }}</strong>
                            (SKU: {{ $labOrder->frame->sku }}, Color: {{ ucfirst($labOrder->frame->color) }},
                            Size: {{ $labOrder->frame->eye_size }}-{{ $labOrder->frame->bridge_size }}-{{ $labOrder->frame->temple_length }})
                        @else
                            Patient / Clinic Supplied Frame
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb; background: #f9fafb; font-weight: 600;">Prescription (Rx)</td>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb;">
                        @php
                            $rxList = collect();
                            if ($labOrder->prescription) {
                                $paired = $labOrder->prescription->examination_id
                                    ? $labOrder->prescription->examination?->prescriptions
                                    : null;
                                $rxList = ($paired && $paired->isNotEmpty())
                                    ? $paired->sortBy(fn ($item) => $item->eye === 'OD' ? 0 : 1)->values()
                                    : collect([$labOrder->prescription]);
                            }
                        @endphp
                        @if($rxList->isNotEmpty())
                            @foreach($rxList as $rxItem)
                                <div style="{{ !$loop->last ? 'margin-bottom: 4px;' : '' }}">
                                    <strong>{{ $rxItem->eye }} ({{ ucfirst($rxItem->rx_type) }}):</strong>
                                    SPH {{ $rxItem->sphere ?? '0.00' }} ·
                                    CYL {{ $rxItem->cylinder ?? '0.00' }} ·
                                    AXIS {{ $rxItem->axis ?? '0' }} ·
                                    PD {{ $rxItem->pd ?? '—' }} mm
                                    @if($rxItem->add !== null)
                                        · ADD {{ $rxItem->add }}
                                    @endif
                                </div>
                            @endforeach
                            @if(filled($labOrder->prescription->notes))
                                <div style="margin-top: 4px;"><em>Rx Notes: {{ $labOrder->prescription->notes }}</em></div>
                            @endif
                        @else
                            Refer to enclosed clinical prescription / notes below.
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb; background: #f9fafb; font-weight: 600;">Lens &amp; Fitting Specs</td>
                    <td style="padding: 8px 10px; border: 1px solid #e5e7eb;">
                        {{ $labOrder->lab_notes ?: ($labOrder->lensCatalog?->name ?? 'Specialty Prescription Lens') }}
                    </td>
                </tr>
            </table>

            <p style="font-size: 13px; color: #4b5563; margin-bottom: 0;">
                Please reply to this email to confirm receipt of the frame and notify us once fabrication &amp; quality inspection are complete.
            </p>
        </div>

        <div style="background: #f9fafb; padding: 14px 24px; border-top: 1px solid #e5e7eb; font-size: 12px; color: #6b7280;">
            M.O.A Optical Clinic (Luzon Branch) · Commercial Unit 1, 138, LTM Building, 186 Area 1-A Luzon Ave., Matandang Balara, Quezon City · Tel: 09088744854
        </div>
    </div>
</body>
</html>
