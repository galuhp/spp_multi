<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kuitansi Pembayaran Lunas</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6; max-width: 600px; margin: 0 auto; padding: 24px;">
    <h2 style="color: #047857; margin-bottom: 8px;">Kuitansi Pembayaran Lunas</h2>
    <p style="margin-top: 0; color: #6b7280;">Terima kasih, pembayaran Anda telah kami terima dan tercatat lunas.</p>

    <table style="width: 100%; border-collapse: collapse; margin: 20px 0; border: 1px solid #e5e7eb;">
        <tr>
            <td style="padding: 10px 12px; border-bottom: 1px solid #e5e7eb; color: #6b7280;">No. Kuitansi</td>
            <td style="padding: 10px 12px; border-bottom: 1px solid #e5e7eb; font-weight: bold;">
                {{ $pembayaran->no_kuitansi ?? '#' . $pembayaran->id }}
            </td>
        </tr>
        <tr>
            <td style="padding: 10px 12px; border-bottom: 1px solid #e5e7eb; color: #6b7280;">Nama Siswa</td>
            <td style="padding: 10px 12px; border-bottom: 1px solid #e5e7eb;">
                {{ $siswa?->nama ?? '-' }} ({{ $siswa?->nisn ?? '-' }})
            </td>
        </tr>
        <tr>
            <td style="padding: 10px 12px; border-bottom: 1px solid #e5e7eb; color: #6b7280;">Tanggal Bayar</td>
            <td style="padding: 10px 12px; border-bottom: 1px solid #e5e7eb;">
                {{ optional($pembayaran->tgl_bayar)->format('d/m/Y') ?? '-' }}
            </td>
        </tr>
        <tr>
            <td style="padding: 10px 12px; border-bottom: 1px solid #e5e7eb; color: #6b7280;">Nominal Dibayar</td>
            <td style="padding: 10px 12px; border-bottom: 1px solid #e5e7eb; font-weight: bold; color: #047857;">
                Rp {{ number_format((int) ($pembayaran->jumlah_bayar ?? 0), 0, ',', '.') }}
            </td>
        </tr>
        <tr>
            <td style="padding: 10px 12px; color: #6b7280;">Status</td>
            <td style="padding: 10px 12px; font-weight: bold; color: #047857;">LUNAS</td>
        </tr>
    </table>

    <p style="font-size: 13px; color: #6b7280;">
        Email ini dikirim secara otomatis oleh sistem E-SPP. Simpan email ini sebagai bukti pembayaran yang sah.
    </p>
</body>
</html>
