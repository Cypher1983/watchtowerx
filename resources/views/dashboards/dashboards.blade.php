<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Monitoring Dashboard</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
  <!-- Chart.js CDN -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
  <style>
    :root{
      --bg: #0f1724;
      --card: #0b1220;
      --muted: #9aa4b2;
      --accent: #6ee7b7;
      --glass: rgba(255,255,255,0.03);
      --card-radius: 12px;
      color-scheme: dark;
    }
    *{box-sizing:border-box}
    html,body{height:100%;margin:0;background:linear-gradient(180deg,#071021 0%, #071829 100%);font-family:'Inter',system-ui,Arial; color:#e6eef6}
    .app{max-width:1280px;margin:20px auto;padding:20px;}
    header{display:flex;align-items:center;justify-content:space-between;margin-bottom:18px}
    header h1{font-size:20px;margin:0;font-weight:600}
    header .meta{color:var(--muted);font-size:13px}

    /* Grid layout */
    .grid{display:grid;grid-template-columns:repeat(12,1fr);gap:16px}

    /* Cards */
    .card{background:var(--card);border-radius:var(--card-radius);padding:14px;box-shadow:0 6px 18px rgba(4,8,15,0.6);}
    .card.small{padding:12px}
    .cards-top{grid-column:span 12;display:flex;gap:12px}
    .summary{flex:1;display:flex;gap:12px}
    .summary .sum-card{flex:1;padding:12px;background:linear-gradient(180deg,rgba(255,255,255,0.02),transparent);border-radius:10px}
    .sum-title{font-size:12px;color:var(--muted)}
    .sum-value{font-size:20px;font-weight:700;margin-top:6px}
    .sum-delta{font-size:12px;color:var(--accent);margin-top:6px}

    /* Main areas */
    .charts{grid-column:span 8;display:grid;grid-template-rows:1fr 260px;gap:12px}
    .chart-row{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}
    .large-chart{grid-column:span 2;padding:12px}

    .feeds{grid-column:span 4;display:flex;flex-direction:column;gap:12px}

    /* Alerts feed */
    .alerts{max-height:440px;overflow:auto}
    .alert{display:flex;gap:12px;padding:10px;border-radius:10px;align-items:flex-start;background:linear-gradient(90deg,rgba(255,255,255,0.01),transparent);}
    .alert .time{font-size:12px;color:var(--muted);min-width:86px}
    .alert .msg{font-size:13px}

    /* Table */
    table{width:100%;border-collapse:collapse;font-size:13px}
    thead th{text-align:left;padding:10px 8px;color:var(--muted);font-weight:600;font-size:12px}
    tbody td{padding:10px 8px;border-top:1px solid rgba(255,255,255,0.03)}
    .status-up{color:#6ee7b7;font-weight:700}
    .status-down{color:#ff7b7b;font-weight:700}

    /* Telegram panel */
    .telegram-list{max-height:200px;overflow:auto}
    .tel-row{display:flex;justify-content:space-between;padding:8px;border-radius:8px}

    /* Buttons */
    .btn-alerts {
    font-family: 'Inter', system-ui, sans-serif;
    font-size: 13px;          /* Matches dashboard text size */
    font-weight: 500;
    background-color: #0f1724;
    color: white;
    padding: 0.5rem 1rem;
    border-radius: 0.5rem;
    text-decoration: none;
    border: none;
    cursor: pointer;
    transition: background-color 0.3s ease;
    }

    .btn-alerts:hover {
    background-color: #3b82f6;
    }

    .btn-telegram {
    font-family: 'Inter', system-ui, sans-serif;
    font-size: 13px;          /* Matches dashboard text size */
    font-weight: 500;
    background-color: #0f1724;
    color: white;
    padding: 0.5rem 1rem;
    border-radius: 0.5rem;
    text-decoration: none;
    border: none;
    font-size: 16px
    cursor: pointer;
    transition: background-color 0.3s ease;
    }

    .btn-telegram:hover {
    background-color: #3b82f6;
    }

    /* responsiveness */
    @media (max-width:1000px){
      .charts{grid-column:span 12}
      .feeds{grid-column:span 12}
      .chart-row{grid-template-columns:1fr}
      .large-chart{grid-column:auto}
      .summary{flex-direction:column}
    }
  </style>
</head>
<body>
  <div class="app">
    <header>
      <div>
        <h1>Monitoring Dashboard</h1>
        <div class="meta">Overview of websites, email processing and notifications</div>
      </div>
      <div class="meta">Updated: <span id="updatedAt">—</span></div>
    </header>

    <div class="grid">

      <!-- Top summary cards -->
      <div class="card cards-top" style="grid-column:1 / -1;display:flex;flex-direction:column;">
        <div class="summary">
          <div class="sum-card">
            <div class="sum-title">Monitored Websites</div>
            <div class="sum-value" id="sitesCount">12</div>
            <div class="sum-delta">+2 this week</div>
          </div>
          <div class="sum-card">
            <div class="sum-title">Emails Processed Today</div>
            <div class="sum-value" id="emailsToday">8,420</div>
            <div class="sum-delta">+6% vs yesterday</div>
          </div>
          <div class="sum-card">
            <div class="sum-title">Uptime (30d avg)</div>
            <div class="sum-value" id="uptimeAvg">99.92%</div>
            <div class="sum-delta">Stable</div>
          </div>
          <div class="sum-card">
            <div class="sum-title">Active Alerts</div>
            <div class="sum-value" id="activeAlerts">3</div>
            <div class="sum-delta" style="color:#ffcc66">2 critical</div>
          </div>
        </div>
      </div>

      <!-- Charts & Trends -->
      <section class="charts">
        <div class="card large-chart">
          <h3 style="margin:0 0 8px 0;font-size:14px">Uptime % (last 30 days)</h3>
          <canvas id="uptimeChart" width='800' height="120"></canvas>
        </div>

        <div class="chart-row">
          <div class="card small">
            <h4 style="margin:0 0 8px 0;font-size:13px">Error Counts (Last 14 days)</h4>
            <canvas id="errorsChart" width='375' height="140"></canvas>
          </div>
          <div class="card small">
            <h4 style="margin:0 0 8px 0;font-size:13px">Email Processing (hourly)</h4>
            <canvas id="emailsChart" width='375' height="140"></canvas>
          </div>
        </div>
      </section>

      <!-- Recent Alerts Feed -->
      <aside class="feeds">
        <div class="card alerts">
          <h3 style="margin:0 0 8px 0;font-size:14px">Recent Alerts</h3>
          <div id="alertsList">
            <!-- alerts injected by JS -->
          </div>
          <a href="{{ url('recent-alerts') }}" class="btn-alerts">View Recent Alerts</a>
        </div>

        <!-- Telegram Activity Panel -->
        <div class="card">
          <h3 style="margin:0 0 8px 0;font-size:14px">Telegram Activity</h3>
          <div class="telegram-list" id="telegramList">
            <!-- messages injected by JS -->
          </div>
          <a href="{{ url('telegram-activity') }}" class="btn-telegram">View Telegram Activity</a>
        </div>

      </aside>

      <!-- System Health Table -->
      <div class="card" style="grid-column:1 / -1;">
        <h3 style="margin:0 0 8px 0;font-size:14px">System Health</h3>
        <div style="overflow:auto">
          <table>
            <thead>
              <tr>
                <th>Site / Source</th>
                <th>Last Check</th>
                <th>Uptime (30d)</th>
                <th>Errors (24h)</th>
                <th>Status</th>
                <th>Notes</th>
              </tr>
            </thead>
            <tbody id="healthTable">
              <!-- rows injected by JS -->
            </tbody>
          </table>
        </div>
      </div>

    </div>
  </div>

  <script>
    // --- sample data ---
    const sampleUptime = Array.from({length:30}, (_,i) => 99 + Math.round(Math.random()*80)/100);
    const sampleDays = Array.from({length:30}, (_,i) => {
      const d = new Date(); d.setDate(d.getDate() - (29-i));
      return d.toLocaleDateString();
    });

    const errors14 = Array.from({length:14}, ()=>Math.floor(Math.random()*50));
    const errorsDays = Array.from({length:14}, (_,i)=>{
      const d=new Date(); d.setDate(d.getDate() - (13-i)); return d.toLocaleDateString();
    });

    const emailsHourly = Array.from({length:24}, ()=>Math.floor(200 + Math.random()*800));
    const hours = Array.from({length:24}, (_,i)=> (i<10? '0'+i : ''+i) + ':00');

    const alerts = [
      {time:'10:29', msg:'Website syncix.consulteaze.com returned 502 (5xx) — Investigating', level:'critical'},
      {time:'09:48', msg:'Email processing queue backlog increased to 4200', level:'warning'},
      {time:'08:02', msg:'SSL certificate expiring for www.blackboardbi.com in 6 days', level:'info'},
      {time:'03:17', msg:'Disk usage on mail-server reached 88%', level:'warning'},
    ];

    const telegram = [
      {time:'10:30', text:'Alert sent to #ops: syncix.consulteaze.com (502) — dispatching'},
      {time:'09:50', text:'Summary: 1 critical, 2 warnings in last 24h'},
      {time:'07:20', text:'Daily digest: 12 sites checked — all but 1 OK'},
    ];

    const health = [
      {name:'syncix.consulteaze.com', last:'10:29', uptime:'99.94%', errors:12, status:'down', notes:'Intermittent 5xx'},
      {name:'www.blackboardbi.com', last:'10:28', uptime:'99.98%', errors:1, status:'up', notes:'OK'},
      {name:'www.360Solution.com', last:'10:12', uptime:'99.70%', errors:34, status:'up', notes:'Queue growth'},
      {name:'www.raprod.com', last:'09:58', uptime:'99.99%', errors:0, status:'up', notes:'OK'},
    ];

    // update header
    document.getElementById('updatedAt').textContent = new Date().toLocaleString();

    // populate alerts
    const alertsList = document.getElementById('alertsList');
    alerts.forEach(a=>{
      const el = document.createElement('div'); el.className='alert';
      el.innerHTML = `<div class="time">${a.time}</div><div class="msg">${a.msg}</div>`;
      alertsList.appendChild(el);
    });

    // telegram list
    const telList = document.getElementById('telegramList');
    telegram.forEach(t=>{
      const r = document.createElement('div'); r.className='tel-row';
      r.innerHTML = `<div style="font-size:13px">${t.text}</div><div style="font-size:12px;color:var(--muted)">${t.time}</div>`;
      telList.appendChild(r);
    });

    // health table
    const tbody = document.getElementById('healthTable');
    health.forEach(h=>{
      const tr = document.createElement('tr');
      tr.innerHTML = `<td>${h.name}</td><td>${h.last}</td><td>${h.uptime}</td><td>${h.errors}</td><td class="${h.status==='up'?'status-up':'status-down'}">${h.status.toUpperCase()}</td><td>${h.notes}</td>`;
      tbody.appendChild(tr);
    });

    // charts
    const uptimeCtx = document.getElementById('uptimeChart');
    new Chart(uptimeCtx, {
      type:'line',
      data:{labels:sampleDays, datasets:[{label:'Uptime %', data:sampleUptime, fill:true, tension:0.3, pointRadius:2}]},
      options:{scales:{y:{beginAtZero:false}}, plugins:{legend:{display:false}}, responsive:false, maintainAspectRatio:false}
    });

    const errorsCtx = document.getElementById('errorsChart');
    new Chart(errorsCtx, {
      type:'bar', data:{labels:errorsDays, datasets:[{label:'Errors', data:errors14, barThickness:18}]},
      options:{plugins:{legend:{display:false}}, responsive:false, maintainAspectRatio:false}
    });

    const emailsCtx = document.getElementById('emailsChart');
    new Chart(emailsCtx, {
      type:'line', data:{labels:hours, datasets:[{label:'Emails/hr', data:emailsHourly, tension:0.3, pointRadius:1}]},
      options:{plugins:{legend:{display:false}}, responsive:false, maintainAspectRatio:false}
    });

  </script>
</body>
</html>

