<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <title>@yield('title', 'WatchTowerX')</title>
    <!--[if mso]>
    <noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
    <![endif]-->
    <style type="text/css">
        /* Reset */
        * { box-sizing: border-box; }
        body, table, td, p, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table { border-collapse: collapse; mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        img { border: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; }

        body {
            margin: 0;
            padding: 0;
            background-color: #0d1117;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            color: #adbac7;
            -webkit-font-smoothing: antialiased;
        }

        .preheader {
            display: none;
            max-height: 0;
            overflow: hidden;
            font-size: 1px;
            color: #0d1117;
            line-height: 1px;
            mso-hide: all;
        }

        .wrapper {
            width: 100%;
            background-color: #0d1117;
            padding: 32px 16px;
        }

        .container {
            max-width: 600px;
            margin: 0 auto;
            background-color: #22272e;
            border: 1px solid #30363d;
            border-radius: 8px;
            overflow: hidden;
        }

        /* Header */
        .header {
            background-color: #161b22;
            padding: 20px 32px;
            border-bottom: 2px solid #6ee7b7;
        }

        .brand {
            font-size: 20px;
            font-weight: 700;
            color: #e6edf3;
            text-decoration: none;
            letter-spacing: -0.3px;
        }

        .brand-accent { color: #6ee7b7; }

        .brand-tagline {
            font-size: 11px;
            color: #768390;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-left: 8px;
            vertical-align: middle;
        }

        /* Status Banner */
        .status-banner {
            padding: 20px 32px;
        }

        .status-banner h1 {
            margin: 0;
            font-size: 20px;
            font-weight: 600;
            line-height: 1.3;
        }

        .status-banner p {
            margin: 6px 0 0;
            font-size: 13px;
            opacity: 0.85;
        }

        /* Content */
        .content {
            padding: 28px 32px 32px;
        }

        .content p {
            color: #adbac7;
            font-size: 14px;
            line-height: 1.7;
            margin: 0 0 16px;
        }

        /* Info Card */
        .info-card {
            background-color: #2a3037;
            border: 1px solid #30363d;
            border-radius: 6px;
            margin: 20px 0;
            overflow: hidden;
        }

        .info-card-header {
            padding: 10px 16px;
            background-color: #161b22;
            border-bottom: 1px solid #30363d;
        }

        .info-card-header h3 {
            margin: 0;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #8b949e;
        }

        .info-card-body {
            padding: 4px 0;
        }

        .info-row {
            display: flex;
            padding: 10px 16px;
            border-bottom: 1px solid #30363d;
            font-size: 14px;
            align-items: baseline;
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            color: #768390;
            font-size: 12px;
            min-width: 150px;
            flex-shrink: 0;
            padding-right: 12px;
            font-weight: 500;
        }

        .info-value {
            color: #e6edf3;
            font-size: 14px;
            word-break: break-all;
            flex: 1;
        }

        /* Alert callout */
        .callout {
            border-radius: 6px;
            padding: 14px 18px;
            margin: 0 0 24px;
            font-size: 14px;
            line-height: 1.6;
        }

        .callout-danger  { background-color: rgba(248,81,73,0.1);  border: 1px solid rgba(248,81,73,0.35);  color: #ffa198; }
        .callout-success { background-color: rgba(63,185,80,0.1);  border: 1px solid rgba(63,185,80,0.35);  color: #7ee787; }
        .callout-warning { background-color: rgba(210,153,34,0.1); border: 1px solid rgba(210,153,34,0.35); color: #e3b341; }
        .callout-info    { background-color: rgba(83,155,245,0.1); border: 1px solid rgba(83,155,245,0.35); color: #79c0ff; }

        /* Badges */
        .badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.2px;
        }

        .badge-danger  { background-color: rgba(248,81,73,0.18);  color: #ffa198; border: 1px solid rgba(248,81,73,0.4); }
        .badge-warning { background-color: rgba(210,153,34,0.18); color: #e3b341; border: 1px solid rgba(210,153,34,0.4); }
        .badge-success { background-color: rgba(63,185,80,0.18);  color: #7ee787; border: 1px solid rgba(63,185,80,0.4); }

        /* Table */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            margin: 0;
        }

        .data-table th {
            background-color: #161b22;
            color: #8b949e;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 10px 14px;
            text-align: left;
            border-bottom: 1px solid #30363d;
        }

        .data-table td {
            padding: 10px 14px;
            color: #adbac7;
            border-bottom: 1px solid #30363d;
            vertical-align: middle;
        }

        .data-table tr:last-child td {
            border-bottom: none;
        }

        .data-table tr:hover td {
            background-color: rgba(255,255,255,0.02);
        }

        /* Code / monospace block */
        .code-block {
            background-color: #161b22;
            border: 1px solid #30363d;
            border-radius: 6px;
            padding: 14px 16px;
            font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
            font-size: 14px;
            color: #6ee7b7;
            word-break: break-all;
            letter-spacing: 0.3px;
            margin: 8px 0;
        }

        /* CTA Button */
        .btn {
            display: inline-block;
            padding: 10px 24px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            text-align: center;
        }

        .btn-primary {
            background-color: #238636;
            color: #ffffff;
            border: 1px solid rgba(63,185,80,0.4);
        }

        /* Footer */
        .footer {
            background-color: #161b22;
            padding: 18px 32px;
            border-top: 1px solid #30363d;
        }

        .footer p {
            color: #768390;
            font-size: 11px;
            line-height: 1.7;
            margin: 0 0 2px;
        }

        .footer .footer-brand {
            color: #8b949e;
            font-weight: 600;
        }

        /* Responsive */
        @media only screen and (max-width: 620px) {
            .wrapper { padding: 16px 12px; }
            .header, .status-banner, .content, .footer { padding-left: 20px !important; padding-right: 20px !important; }
            .info-label { min-width: 100px; }
        }
    </style>
</head>
<body>
    <div class="preheader">@yield('preheader', 'WatchTowerX Notification')</div>

    <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
        <tr>
            <td class="wrapper" style="background-color:#0d1117; padding: 32px 16px;">
                <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" style="max-width:600px; margin:0 auto;">
                    <tr>
                        <td class="container" style="background-color:#22272e; border:1px solid #30363d; border-radius:8px; overflow:hidden;">
                            <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">

                                {{-- Header --}}
                                <tr>
                                    <td class="header" style="background-color:#161b22; padding:20px 32px; border-bottom:2px solid #6ee7b7;">
                                        <span class="brand" style="font-size:20px; font-weight:700; color:#e6edf3; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif; letter-spacing:-0.3px;">
                                            Watch<span class="brand-accent" style="color:#6ee7b7;">Tower</span><span style="color:#6ee7b7;">X</span>
                                        </span>
                                        <span class="brand-tagline" style="font-size:10px; color:#768390; letter-spacing:1.2px; text-transform:uppercase; margin-left:10px; vertical-align:middle; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                                            Monitoring
                                        </span>
                                    </td>
                                </tr>

                                {{-- Status Banner --}}
                                @hasSection('status-banner')
                                <tr>
                                    <td>@yield('status-banner')</td>
                                </tr>
                                @endif

                                {{-- Main Content --}}
                                <tr>
                                    <td class="content" style="padding:28px 32px 32px; background-color:#22272e;">
                                        @yield('content')
                                    </td>
                                </tr>

                                {{-- Footer --}}
                                <tr>
                                    <td class="footer" style="background-color:#161b22; padding:18px 32px; border-top:1px solid #30363d;">
                                        @yield('footer-extra')
                                        <p style="color:#768390; font-size:11px; line-height:1.7; margin:0; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                                            <span class="footer-brand" style="color:#8b949e; font-weight:600;">WatchTowerX</span> &mdash; Website Monitoring &amp; Alert System
                                        </p>
                                        <p style="color:#484f58; font-size:11px; line-height:1.7; margin:3px 0 0; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                                            &copy; {{ date('Y') }} WatchTowerX. This is an automated notification.
                                        </p>
                                    </td>
                                </tr>

                            </table>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
