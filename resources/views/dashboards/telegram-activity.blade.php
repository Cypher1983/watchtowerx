<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Telegram Activity - Monitoring Dashboard</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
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
    .activity-item {
      margin-bottom: 1rem;
      border-bottom: 1px solid #334155;
      padding-bottom: 1rem;
    }
    .activity-item:last-child {
      border-bottom: none;
    }
    .activity-time {
      color: #94a3b8;
      font-size: 0.9rem;
      margin-bottom: 0.3rem;
    }
    .activity-message {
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
  <h1>Telegram Activity</h1>

  <div class="card">
    <div class="activity-item">
      <div class="activity-time">10:30</div>
      <div class="activity-message">Alert sent to #ops: syncix.consulteaze.com (502) — dispatching</div>
    </div>
    <div class="activity-item">
      <div class="activity-time">09:50</div>
      <div class="activity-message">Summary: 1 critical, 2 warnings in last 24h</div>
    </div>
    <div class="activity-item">
      <div class="activity-time">07:20</div>
      <div class="activity-message">Daily digest: 12 sites checked — all but 1 OK</div>
    </div>
  </div>

  <a href="{{ url('/') }}" class="button">← Back to Dashboard</a>
</body>
</html>
