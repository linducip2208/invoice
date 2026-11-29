<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="margin:0;padding:24px;background:#f6f7fb;font-family:-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a;">
<div style="max-width:640px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e5e7eb;">
    <div style="padding:24px 28px;background:linear-gradient(135deg,#6d4ae0,#a78bfa);color:#ffffff;">
        <div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;opacity:.85;">Invocely</div>
        <h1 style="margin:6px 0 0;font-size:22px;">{{ ucfirst(str_replace('_', ' ', $subscription->report_type)) }}</h1>
        <div style="margin-top:6px;font-size:13px;opacity:.9;">{{ $periodLabel }}</div>
    </div>

    <div style="padding:24px 28px;">
        <p style="margin:0 0 16px;font-size:14px;color:#475569;">
            Halo {{ $subscription->user?->name ?? 'there' }}, berikut ringkasan periode
            {{ $periodLabel }}.
        </p>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;">
            <tr>
                <td style="padding:8px 0;color:#64748b;">Jumlah invoice</td>
                <td style="padding:8px 0;text-align:right;font-weight:700;">{{ number_format($summary['count']) }}</td>
            </tr>
            <tr>
                <td style="padding:8px 0;color:#64748b;">Total ditagihkan</td>
                <td style="padding:8px 0;text-align:right;font-weight:700;">{{ $summary['currency'] }} {{ number_format($summary['invoiced'], 2, ',', '.') }}</td>
            </tr>
            <tr>
                <td style="padding:8px 0;color:#64748b;">Sudah dibayar</td>
                <td style="padding:8px 0;text-align:right;font-weight:700;">{{ $summary['currency'] }} {{ number_format($summary['paid'], 2, ',', '.') }}</td>
            </tr>
            <tr style="border-top:1px solid #e5e7eb;">
                <td style="padding:10px 0;color:#0f172a;font-weight:700;">Masih tertagih</td>
                <td style="padding:10px 0;text-align:right;font-weight:800;color:#6d4ae0;">{{ $summary['currency'] }} {{ number_format($summary['outstanding'], 2, ',', '.') }}</td>
            </tr>
            <tr>
                <td style="padding:8px 0;color:#64748b;">Invoice lewat jatuh tempo</td>
                <td style="padding:8px 0;text-align:right;font-weight:700;color:#b91c1c;">{{ number_format($summary['overdue']) }}</td>
            </tr>
        </table>

        @if(count($rows) > 0)
            <h2 style="margin:24px 0 8px;font-size:14px;color:#0f172a;">Invoice ({{ count($rows) }})</h2>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:12px;">
                <thead>
                <tr style="background:#f1f5f9;color:#475569;">
                    <th align="left" style="padding:8px;border-bottom:1px solid #e5e7eb;">No</th>
                    <th align="left" style="padding:8px;border-bottom:1px solid #e5e7eb;">Klien</th>
                    <th align="left" style="padding:8px;border-bottom:1px solid #e5e7eb;">Status</th>
                    <th align="right" style="padding:8px;border-bottom:1px solid #e5e7eb;">Sisa</th>
                </tr>
                </thead>
                <tbody>
                @foreach(array_slice($rows, 0, 20) as $row)
                    <tr>
                        <td style="padding:8px;border-bottom:1px solid #f1f5f9;font-family:monospace;">{{ $row['invoice_no'] }}</td>
                        <td style="padding:8px;border-bottom:1px solid #f1f5f9;">{{ $row['client'] ?? '—' }}</td>
                        <td style="padding:8px;border-bottom:1px solid #f1f5f9;">{{ $row['status'] }}</td>
                        <td style="padding:8px;border-bottom:1px solid #f1f5f9;text-align:right;">{{ number_format((float) $row['balance_due'], 2, ',', '.') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if(count($rows) > 20)
                <p style="font-size:12px;color:#64748b;margin:8px 0 0;">… dan {{ count($rows) - 20 }} invoice lain di lampiran CSV.</p>
            @endif
        @else
            <p style="font-size:13px;color:#64748b;margin:20px 0 0;">Tidak ada invoice pada periode ini.</p>
        @endif

        <p style="margin:24px 0 0;font-size:12px;color:#94a3b8;">
            Lampiran CSV berisi seluruh invoice periode ini. Ubah jadwal atau berhenti berlangganan
            di menu Scheduled Reports.
        </p>
    </div>
</div>
</body>
</html>
