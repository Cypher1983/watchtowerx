@extends('emails.layouts.base')

@section('title', 'Welcome to WatchTowerX')
@section('preheader', 'Your WatchTowerX account has been created. Find your login credentials inside.')

@section('status-banner')
<div style="background: linear-gradient(135deg, rgba(110,231,183,0.12) 0%, rgba(110,231,183,0.04) 100%); border-bottom: 1px solid rgba(110,231,183,0.2); padding: 22px 32px;">
    <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
        <tr>
            <td valign="middle">
                <h1 style="margin:0; font-size:19px; font-weight:700; color:#6ee7b7; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif; line-height:1.3;">
                    Welcome, {{ $user->name }}!
                </h1>
                <p style="margin:4px 0 0; font-size:13px; color:#768390; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                    Your account has been created successfully
                </p>
            </td>
        </tr>
    </table>
</div>
@endsection

@section('content')
{{-- Welcome callout --}}
<div class="callout callout-success" style="background-color:rgba(110,231,183,0.08); border:1px solid rgba(110,231,183,0.25); color:#6ee7b7; border-radius:6px; padding:14px 18px; margin:0 0 24px; font-size:14px; line-height:1.6; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
    You now have access to the <strong style="color:#e6edf3;">WatchTowerX</strong> monitoring dashboard. Use the credentials below to sign in for the first time.
</div>

{{-- Account Details Card --}}
<div style="background-color:#2a3037; border:1px solid #30363d; border-radius:6px; margin:0 0 20px; overflow:hidden;">
    <div style="padding:10px 16px; background-color:#161b22; border-bottom:1px solid #30363d;">
        <h3 style="margin:0; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:0.6px; color:#8b949e; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
            Account Details
        </h3>
    </div>
    <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
        <tr>
            <td style="padding:10px 16px; border-bottom:1px solid #30363d;">
                <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Name</span>
                <span style="color:#e6edf3; font-size:14px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ $user->name }}</span>
            </td>
        </tr>
        <tr>
            <td style="padding:10px 16px; border-bottom:1px solid #30363d;">
                <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Email Address</span>
                <span style="color:#79c0ff; font-size:14px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ $user->email }}</span>
            </td>
        </tr>
        <tr>
            <td style="padding:10px 16px; border-bottom:1px solid #30363d;">
                <span style="display:block; color:#768390; font-size:12px; font-weight:500; margin-bottom:8px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                    Temporary Password
                </span>
                <div style="background-color:#161b22; border:1px solid #30363d; border-radius:6px; padding:12px 16px; font-family:'SFMono-Regular',Consolas,'Liberation Mono',Menlo,monospace; font-size:15px; color:#6ee7b7; word-break:break-all; letter-spacing:0.5px;">
                    {{ $password }}
                </div>
            </td>
        </tr>
        <tr>
            <td style="padding:10px 16px;">
                <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Dashboard URL</span>
                <span style="color:#79c0ff; font-size:14px; word-break:break-all; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ config('app.url') }}</span>
            </td>
        </tr>
    </table>
</div>

{{-- Security warning --}}
<div style="background-color:rgba(210,153,34,0.08); border:1px solid rgba(210,153,34,0.25); border-radius:6px; padding:14px 18px; margin:0 0 24px; font-size:13px; line-height:1.6; color:#e3b341; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
    <strong style="color:#f0c24b;">⚠️ Security Notice:</strong>
    This is a temporary password. Please change it immediately after your first login to keep your account secure.
</div>

<p style="color:#adbac7; font-size:14px; line-height:1.7; margin:0; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
    If you have any questions or need assistance, please contact your system administrator.
</p>
@endsection

@section('footer-extra')
<p style="color:#768390; font-size:11px; line-height:1.7; margin:0 0 3px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
    Account created on {{ $user->created_at->format('Y-m-d H:i:s T') }}
</p>
@endsection
