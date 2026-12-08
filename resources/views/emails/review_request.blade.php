<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Share Your Feedback</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            line-height: 1.6;
            color: #1e293b;
            background-color: #f8fafc;
            margin: 0;
            padding: 20px;
        }
        .container {
            max-width: 600px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            overflow: hidden;
        }
        .header {
            background: {{ $primary_color ?? '#4b49ac' }};
            color: #ffffff;
            text-align: center;
            padding: 28px 20px;
        }
        .header h1 {
            margin: 0;
            font-size: 22px;
        }
        .header p {
            margin: 6px 0 0;
            opacity: 0.92;
            font-size: 14px;
        }
        .content {
            padding: 28px 24px;
        }
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin: 18px 0;
            font-size: 14px;
        }
        .info-table th {
            background-color: #f8fafc;
            padding: 10px 12px;
            text-align: left;
            color: #475569;
            border-bottom: 1px solid #e2e8f0;
            width: 38%;
        }
        .info-table td {
            padding: 10px 12px;
            border-bottom: 1px solid #e2e8f0;
            color: #0f172a;
        }
        .cta-wrap {
            text-align: center;
            margin: 28px 0 18px;
        }
        .cta-btn {
            display: inline-block;
            background-color: {{ $primary_color ?? '#4b49ac' }};
            color: #ffffff !important;
            text-decoration: none;
            padding: 14px 30px;
            border-radius: 8px;
            font-weight: bold;
            font-size: 15px;
        }
        .fallback-url {
            font-size: 12px;
            color: #64748b;
            word-break: break-all;
            margin-top: 12px;
        }
        .footer {
            text-align: center;
            padding: 18px 20px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            font-size: 12px;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>{{ $form_title ?? "We'd Love Your Feedback!" }}</h1>
            <p>{{ $company_title ?? 'Beauty Salon' }}</p>
        </div>

        <div class="content">
            <p>Dear <strong>{{ $customer_name }}</strong>,</p>
            <p>Thank you for visiting <strong>{{ $company_title ?? 'Beauty Salon' }}</strong>! Your appointment has been completed, and we would really appreciate a quick review of your experience.</p>

            <table class="info-table">
                <tr>
                    <th>Invoice Number</th>
                    <td>#{{ $invoice_number }}</td>
                </tr>
                <tr>
                    <th>Appointment Date</th>
                    <td>{{ $due_date }} {{ !empty($due_time) ? ('at ' . $due_time) : '' }}</td>
                </tr>
                @if(!empty($services))
                <tr>
                    <th>Services</th>
                    <td>{{ $services }}</td>
                </tr>
                @endif
                @if(!empty($performer_name))
                <tr>
                    <th>Performed By</th>
                    <td>{{ $performer_name }}</td>
                </tr>
                @endif
            </table>

            <div class="cta-wrap">
                <a href="{{ $review_url }}" target="_blank" class="cta-btn">
                    &#9733; Leave a Review
                </a>
                <p class="fallback-url">
                    If the button above doesn't work, copy and paste this link into your browser:<br>
                    <a href="{{ $review_url }}" style="color: {{ $primary_color ?? '#4b49ac' }};">{{ $review_url }}</a>
                </p>
            </div>
        </div>

        <div class="footer">
            <p>This is an automated review invitation from {{ $company_title ?? 'Beauty Salon' }}.</p>
            <p>&copy; {{ date('Y') }} {{ $company_title ?? 'Beauty Salon' }}. All rights reserved.</p>
        </div>
    </div>
</body>
</html>
