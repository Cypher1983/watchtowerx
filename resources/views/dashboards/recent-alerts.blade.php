<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Recent Alerts - Monitoring Dashboard</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    body {
      background-color: #0f172a;
      color: #f8fafc;
      font-family: 'Inter', sans-serif;
      margin: 0;
      padding: 2rem;
    }
    h1 {
      font-size: 1.8rem;
      font-weight: 600;
      margin-bottom: 1.5rem;
    }
    .card {
      background-color: #1e293b;
      border-radius: 0.75rem;
      padding: 1.5rem;
      margin-bottom: 1.5rem;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
    }
    .alert-item {
      margin-bottom: 1rem;
      border-bottom: 1px solid #334155;
      padding-bottom: 1rem;
    }
    .alert-item:last-child {
      border-bottom: none;
    }
    .alert-time {
      color: #94a3b8;
      font-size: 0.9rem;
      margin-bottom: 0.3rem;
    }
    .alert-message {
      font-size: 1rem;
    }
    a.button {
      display: inline-block;
      background-color: #1e293b;
      color: white;
      padding: 0.6rem 1.2rem;
      border-radius: 0.5rem;
      text-decoration: none;
      font-weight: 500;
      transition: background-color 0.2s;
    }
    a.button:hover {
      background-color:#3b82f6;
    }
  </style>
</head>
<body>
  <h1>Recent Alerts</h1>

  <div class="card">
    <div class="alert-item">
      <div class="alert-time">10:29</div>
      <div class="alert-message">Website syncix.consulteaze.com returned 502 (5xx) — Investigating</div>
    </div>
    <div class="alert-item">
      <div class="alert-time">09:48</div>
      <div class="alert-message">Email processing queue backlog increased to 4200</div>
    </div>
    <div class="alert-item">
      <div class="alert-time">08:02</div>
      <div class="alert-message">SSL certificate expiring for www.blackboardbi.com in 6 days</div>
    </div>
    <div class="alert-item">
      <div class="alert-time">03:17</div>
      <div class="alert-message">Disk usage on mail-server reached 88%</div>
    </div>
  </div>

  <a href="{{ url('/') }}" class="button">← Back to Dashboard</a>
</body>
</html>
