
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>New Contact Enquiry</title>
</head>
<body style="margin:0;padding:24px;background:#f4f6fa;font-family:Arial,sans-serif;color:#253047;">
    <div style="max-width:650px;margin:auto;background:#fff;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;">
        <div style="padding:24px;background:#206bc4;color:#fff;">
            <h2 style="margin:0;color:#fff;">Microfinance Cloud</h2>
            <p style="margin:8px 0 0;color:#fff;">New Website Contact Enquiry</p>
        </div>
        <div style="padding:24px;">
            <p>A new enquiry has been submitted through the website contact form.</p>
            <table style="width:100%;border-collapse:collapse;font-size:14px;">
                <tbody>
                    <tr><th style="padding:12px;border-bottom:1px solid #eee;text-align:left;">Full Name</th><td style="padding:12px;border-bottom:1px solid #eee;">{{ $enquiry['name'] }}</td></tr>
                    <tr><th style="padding:12px;border-bottom:1px solid #eee;text-align:left;">Email</th><td style="padding:12px;border-bottom:1px solid #eee;">{{ $enquiry['email'] }}</td></tr>
                    <tr><th style="padding:12px;border-bottom:1px solid #eee;text-align:left;">Phone</th><td style="padding:12px;border-bottom:1px solid #eee;">{{ $enquiry['phone'] ?? 'Not provided' }}</td></tr>
                    <tr><th style="padding:12px;border-bottom:1px solid #eee;text-align:left;">Institution</th><td style="padding:12px;border-bottom:1px solid #eee;">{{ $enquiry['institution'] ?? 'Not provided' }}</td></tr>
                    <tr><th style="padding:12px;border-bottom:1px solid #eee;text-align:left;">Subject</th><td style="padding:12px;border-bottom:1px solid #eee;">{{ $enquiry['subject'] }}</td></tr>
                </tbody>
            </table>
            <h3 style="margin-top:24px;">Message</h3>
            <div style="padding:16px;background:#f4f6fa;border-radius:6px;white-space:pre-wrap;overflow-wrap:anywhere;">{{ $enquiry['message'] }}</div>
            <p style="margin-top:24px;font-size:13px;color:#667085;">Reply to this email to respond directly to the sender.</p>
        </div>
        <div style="padding:16px;background:#f8fafc;text-align:center;font-size:12px;color:#667085;">
            Microfinance Cloud | Dar es Salaam, Tanzania
        </div>
    </div>
</body>
</html>
