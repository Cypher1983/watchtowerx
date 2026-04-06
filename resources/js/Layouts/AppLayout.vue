<template>
  <div class="app">
    <header>
      <div class="header-left">
        <MonitoringLogo size="small" :show-text="false" class="header-logo" />
        <div class="header-text">
          <h1>{{ title || 'Monitoring Dashboard' }}</h1>
          <div class="meta">{{ subtitle || 'Overview of websites, email processing and notifications' }}</div>
        </div>
      </div>
      <div class="header-actions">
        <div class="meta">Updated: <span>{{ formattedTime }}</span></div>
        <div v-if="$page.props.auth.user" class="user-menu">
          <Dropdown align="right" width="48">
            <template #trigger>
              <button class="user-button">
                {{ $page.props.auth.user.name }}
                <svg class="dropdown-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                  <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                </svg>
              </button>
            </template>
            <template #content>
              <DropdownLink :href="route('profile.edit')">Profile</DropdownLink>
              <DropdownSeparator />
              <DropdownLink :href="route('scheduled-tasks.index')">Scheduled Tasks</DropdownLink>
              <DropdownSeparator />
              <DropdownLink :href="route('settings.index')">Settings</DropdownLink>
              <DropdownSeparator />
              <DropdownLink :href="route('logout')" method="post" as="button">Log Out</DropdownLink>
            </template>
          </Dropdown>
        </div>
        <div v-else class="auth-links">
          <Link :href="route('login')" class="auth-link">Login</Link>
          <Link :href="route('register')" class="auth-link">Register</Link>
        </div>
      </div>
    </header>
    
    <slot />
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import Dropdown from '@/Components/Dropdown.vue'
import DropdownLink from '@/Components/DropdownLink.vue'
import DropdownSeparator from '@/Components/DropdownSeparator.vue'
import MonitoringLogo from '@/Components/MonitoringLogo.vue'

defineProps({
  title: String,
  subtitle: String
})

const formattedTime = computed(() => {
  return new Date().toLocaleString()
})
</script>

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
.app{max-width: 1600px;margin:20px auto;padding:20px;}
header{display:flex;align-items:center;justify-content:space-between;margin-bottom:18px}
header h1{font-size:20px;margin:0;font-weight:600}
header .meta{color:var(--muted);font-size:13px}

/* Header layout */
.header-left{display:flex;align-items:center;gap:12px}
.header-logo{flex-shrink:0}
.header-text{flex:1}

/* Header actions */
.header-actions{display:flex;align-items:center;gap:16px}
.user-menu{position:relative}
.user-button{
  display:flex;align-items:center;gap:8px;
  background:rgba(255,255,255,0.05);
  border:1px solid rgba(255,255,255,0.1);
  border-radius:8px;
  padding:8px 12px;
  color:var(--accent);
  font-size:13px;
  cursor:pointer;
  transition:all 0.2s ease;
}
.user-button:hover{background:rgba(255,255,255,0.1)}
.dropdown-icon{width:16px;height:16px}
.auth-links{display:flex;gap:12px}
.auth-link{
  color:var(--accent);
  text-decoration:none;
  font-size:13px;
  padding:8px 12px;
  border-radius:6px;
  transition:background-color 0.2s ease;
}
.auth-link:hover{background:rgba(255,255,255,0.1)}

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
.btn-alerts, .btn-telegram, .button {
  font-family: 'Inter', system-ui, sans-serif;
  font-size: 13px;
  font-weight: 500;
  background-color: #0f1724;
  color: white;
  padding: 0.5rem 1rem;
  border-radius: 0.5rem;
  text-decoration: none;
  border: none;
  cursor: pointer;
  transition: background-color 0.3s ease;
  display: inline-block;
}

.btn-alerts:hover, .btn-telegram:hover, .button:hover {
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

/* Alert and Activity pages styling */
.alert-item, .activity-item {
  margin-bottom: 1rem;
  border-bottom: 1px solid rgba(255,255,255,0.1);
  padding-bottom: 1rem;
}
.alert-item:last-child, .activity-item:last-child {
  border-bottom: none;
}
.alert-time, .activity-time {
  color: var(--muted);
  font-size: 0.9rem;
  margin-bottom: 0.3rem;
}
.alert-message, .activity-message {
  font-size: 1rem;
}
</style>