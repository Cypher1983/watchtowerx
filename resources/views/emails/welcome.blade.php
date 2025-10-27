<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome to WatchTowerX</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            color: #333;
        }

        .container {
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
        }

        .welcome {
            background: #d4edda;
            border: 1px solid #c3e6cb;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }

        .credentials {
            background: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
            border-left: 4px solid #007bff;
        }

        .password {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 3px;
            padding: 10px;
            margin: 10px 0;
            font-family: monospace;
            font-size: 14px;
            word-break: break-all;
        }

        .footer {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #dee2e6;
            font-size: 12px;
            color: #666;
        }

        h1 {
            color: #28a745;
        }

        .important {
            color: #856404;
            font-weight: bold;
        }
    </style>
</head>

<body>
    <div class="container">
        <h1>Welcome to WatchTowerX!</h1>

        <div class="welcome">
            <strong>Welcome {{ $user->name }}!</strong> Your account has been created successfully.
        </div>

        <div class="credentials">
            <h3>Your Account Details:</h3>
            <p><strong>Email:</strong> {{ $user->email }}</p>
            <p><strong>Temporary Password:</strong></p>
            <div class="password">{{ $password }}</div>
            <p class="important">⚠️ Please change your password after your first login for security reasons.</p>
        </div>

        <p>You can now access the WatchTowerX monitoring dashboard at {{ config('app.url') }}.</p>

        <p>If you have any questions or need assistance, please don't hesitate to contact your system administrator.</p>

        <div class="footer">
            <p>This account was created on {{ $user->created_at->format('Y-m-d H:i:s T') }}</p>
            <p>WatchTowerX - Website Monitoring & Alert System</p>
        </div>
    </div>
</body>

</html>
