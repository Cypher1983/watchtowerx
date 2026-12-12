<template>
    <Head title="Settings" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-light">Settings</h1>
                    <p class="text-sm text-muted mt-1">Configure your application settings</p>
                </div>
            </div>
        </template>

        <div class="pt-6">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8 flex flex-col lg:flex-row gap-6 lg:items-start">

                <!-- Settings menu: this page's sections plus email monitors, users and roles -->
                <div class="lg:w-60 shrink-0">
                    <SettingsNav :active-tab="activeTab" @select="setTab" />
                </div>

                <!-- Section content — constrained to viewport so the page body never scrolls -->
                <div class="flex-1 min-w-0 overflow-y-auto pb-6" style="max-height: calc(100vh - 230px)">

                <!-- ── General Tab ─────────────────────────────────────── -->
                <div v-show="activeTab === 'general'">
                    <div class="space-y-6">
                        <!-- Appearance -->
                        <div class="settings-card">
                            <h4 class="settings-card-title">Appearance</h4>
                            <p class="settings-card-desc">Customize the application's visual theme</p>
                            <div class="flex items-center justify-between py-3">
                                <div class="flex-1">
                                    <h5 class="text-sm font-medium text-light">Theme Preference</h5>
                                    <p class="text-xs text-muted mt-1">
                                        Current: {{ currentThemeOption?.label || 'Unknown' }}
                                        <span v-if="currentTheme === 'auto'">(Using {{ resolvedTheme }})</span>
                                    </p>
                                </div>
                                <div class="flex gap-2">
                                    <button v-for="option in themeOptions" :key="option.value" @click="updateTheme(option.value)" class="theme-btn" :class="{ 'theme-btn-active': currentTheme === option.value, 'theme-btn-disabled': isThemeUpdating }" :disabled="isThemeUpdating" :title="option.description" :aria-label="option.label" :aria-pressed="currentTheme === option.value">
                                        <svg v-if="option.icon === 'moon'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" /></svg>
                                        <svg v-else-if="option.icon === 'sun'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                                        <svg v-else-if="option.icon === 'squares'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM14 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zM14 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z" /></svg>
                                        <svg v-else-if="option.icon === 'computer'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Monitoring -->
                        <div class="settings-card">
                            <h4 class="settings-card-title">Monitoring</h4>
                            <p class="settings-card-desc">Global defaults for URL checks and resource alerting</p>
                            <div class="space-y-4">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between py-3 border-b border-(--border-secondary)">
                                    <div class="flex-1">
                                        <h5 class="text-sm font-medium text-light">Monitoring Alerts Channel</h5>
                                        <p class="text-xs text-muted mt-1">Telegram channel for site and server alerts (down, recovered, silent beacon, resource levels). A site can name its own channel instead.</p>
                                    </div>
                                    <form class="flex items-center gap-2" @submit.prevent="saveMonitoringChannel">
                                        <select v-model="monitoringChannelId" class="timeout-input channel-select" :disabled="isSavingMonitoringChannel" aria-label="Monitoring alerts channel">
                                            <option :value="null">None — no Telegram alerts</option>
                                            <option v-for="channel in activeTelegramChannels" :key="channel.id" :value="channel.id">{{ channel.name }}</option>
                                        </select>
                                        <button type="submit" class="save-btn" :disabled="isSavingMonitoringChannel">{{ isSavingMonitoringChannel ? 'Saving...' : 'Save' }}</button>
                                    </form>
                                </div>
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between py-3 border-b border-(--border-secondary)">
                                    <div class="flex-1">
                                        <h5 class="text-sm font-medium text-light">URL Monitor Timeout (Seconds)</h5>
                                        <p class="text-xs text-muted mt-1">Per-request timeout for each URL monitoring attempt. Lower values improve alert speed.</p>
                                    </div>
                                    <form class="flex items-center gap-2" @submit.prevent="saveUrlMonitorTimeout">
                                        <input v-model.number="urlMonitorTimeoutSeconds" type="number" min="1" max="120" step="1" class="timeout-input" :disabled="isSavingUrlMonitorTimeout" aria-label="URL monitor timeout in seconds">
                                        <button type="submit" class="save-btn" :disabled="isSavingUrlMonitorTimeout">{{ isSavingUrlMonitorTimeout ? 'Saving...' : 'Save' }}</button>
                                    </form>
                                </div>
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between py-3 border-b border-(--border-secondary)">
                                    <div class="flex-1">
                                        <h5 class="text-sm font-medium text-light">Beacon Silence Threshold (Minutes)</h5>
                                        <p class="text-xs text-muted mt-1">Minutes without a beacon signal before a missing-beacon alert fires. Global default — can be overridden per server.</p>
                                    </div>
                                    <form class="flex items-center gap-2" @submit.prevent="saveBeaconSilenceThreshold">
                                        <input v-model.number="beaconSilenceThresholdMinutes" type="number" min="1" max="60" step="1" class="timeout-input" :disabled="isSavingBeaconSilenceThreshold" aria-label="Beacon silence threshold in minutes">
                                        <button type="submit" class="save-btn" :disabled="isSavingBeaconSilenceThreshold">{{ isSavingBeaconSilenceThreshold ? 'Saving...' : 'Save' }}</button>
                                    </form>
                                </div>
                                <div class="flex flex-col gap-3 py-3">
                                    <div>
                                        <h5 class="text-sm font-medium text-light">Resource Alert Thresholds (%)</h5>
                                        <p class="text-xs text-muted mt-1">CPU/RAM/Disk percentage levels that trigger alerts when crossed. Global default — can be overridden per server.</p>
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        <span v-for="t in thresholds" :key="t" class="threshold-tag">
                                            {{ t }}%
                                            <button type="button" class="threshold-tag-remove" :disabled="isSavingThresholds" @click="removeThreshold(t)" aria-label="Remove threshold">×</button>
                                        </span>
                                    </div>
                                    <form class="flex items-center gap-2" @submit.prevent="addThreshold">
                                        <input v-model.number="newThreshold" type="number" min="1" max="99" step="1" placeholder="e.g. 85" class="timeout-input" :disabled="isSavingThresholds" aria-label="New threshold percentage">
                                        <button type="submit" class="save-btn" :disabled="isSavingThresholds || !newThreshold">Add</button>
                                        <button type="button" class="save-btn" :disabled="isSavingThresholds" @click="saveThresholds">{{ isSavingThresholds ? 'Saving...' : 'Save' }}</button>
                                    </form>
                                </div>
                            </div>
                        </div>


                        <EnvironmentAlertPolicies :policies="environmentAlertPolicies" />

                        <!-- Ops Board -->
                        <div class="settings-card">
                            <h4 class="settings-card-title">Ops Board</h4>
                            <p class="settings-card-desc">The TV screens that show the Ops Board wall</p>
                            <div class="flex items-center justify-between py-3">
                                <div class="flex-1">
                                    <h5 class="text-sm font-medium text-light">Ops Board sounds</h5>
                                    <p class="text-xs text-muted mt-1">Alert sounds on the TV screens. While off, every screen stays silent, whatever its own sound button says.</p>
                                </div>
                                <ToggleSwitch label="Ops Board sounds" :is-active="Boolean(config?.ops_board_sounds)" :disabled="isSettingLoading('ops_board_sounds')" @toggle="toggleSetting('ops_board_sounds')" />
                            </div>
                            <form class="flex flex-col gap-3 py-3 border-t border-(--border-secondary)" @submit.prevent="saveIdleClock">
                                <div>
                                    <label for="ops-board-idle-minutes" class="text-sm font-medium text-light">Clock when quiet</label>
                                    <p class="text-xs text-muted mt-1">After this many quiet minutes (nothing down, nothing new on the timeline), the TV shows a clock until something needs attention. Leave blank to keep the board up.</p>
                                    <input id="ops-board-idle-minutes" v-model="idleClockForm.ops_board_idle_minutes" type="number" min="1" max="1440" step="1" placeholder="Off" class="timeout-input mt-2" :disabled="idleClockForm.processing">
                                    <InputError :message="idleClockForm.errors.ops_board_idle_minutes" class="mt-1" />
                                </div>
                                <div>
                                    <label for="ops-board-idle-url" class="text-sm font-medium text-light">Clock page</label>
                                    <p class="text-xs text-muted mt-1">The https page the TV shows. Leave blank for https://clockie.app/</p>
                                    <input id="ops-board-idle-url" v-model="idleClockForm.ops_board_idle_url" type="url" maxlength="255" placeholder="https://clockie.app/" class="timeout-input resolv-input mt-2" :disabled="idleClockForm.processing">
                                    <InputError :message="idleClockForm.errors.ops_board_idle_url" class="mt-1" />
                                </div>
                                <div>
                                    <button type="submit" class="save-btn" :disabled="idleClockForm.processing">{{ idleClockForm.processing ? 'Saving...' : 'Save' }}</button>
                                </div>
                            </form>
                        </div>

                        <!-- Resolv -->
                        <div class="settings-card">
                            <h4 class="settings-card-title">Resolv</h4>
                            <p class="settings-card-desc">Connect to Resolv to see its tickets on the Ops Board and open a ticket for each confirmed outage</p>
                            <div class="space-y-4">
                                <div class="flex items-center justify-between py-3 border-b border-(--border-secondary)">
                                    <div class="flex-1">
                                        <h5 class="text-sm font-medium text-light">Resolv Integration</h5>
                                        <p class="text-xs text-muted mt-1">While off, WatchTowerX makes no calls to Resolv.</p>
                                    </div>
                                    <ToggleSwitch label="Resolv integration" :is-active="Boolean(config?.resolv_integration)" :disabled="isSettingLoading('resolv_integration')" @toggle="toggleSetting('resolv_integration')" />
                                </div>
                                <form class="flex flex-col gap-3 py-3" @submit.prevent="saveResolvConnection">
                                    <div>
                                        <label for="resolv-base-url" class="text-sm font-medium text-light">Resolv URL</label>
                                        <p class="text-xs text-muted mt-1">The address of the Resolv app, for example https://resolv.example.com</p>
                                        <input id="resolv-base-url" v-model="resolvForm.resolv_base_url" type="url" maxlength="255" placeholder="https://resolv.example.com" class="timeout-input resolv-input mt-2" :disabled="resolvForm.processing">
                                        <InputError :message="resolvForm.errors.resolv_base_url" class="mt-1" />
                                    </div>
                                    <div>
                                        <label for="resolv-api-key" class="text-sm font-medium text-light">Integration key</label>
                                        <p class="text-xs text-muted mt-1">
                                            <template v-if="config?.resolv_api_key_set">A key is saved. Leave this blank to keep it.</template>
                                            <template v-else>Create it in Resolv under Admin → API Keys, with the tickets:read, tickets:read-internal, summary:read and tickets:write scopes.</template>
                                        </p>
                                        <input id="resolv-api-key" v-model="resolvForm.resolv_api_key" type="password" autocomplete="new-password" maxlength="255" :placeholder="config?.resolv_api_key_set ? 'Saved key kept' : 'rsv_…'" class="timeout-input resolv-input mt-2" :disabled="resolvForm.processing">
                                        <InputError :message="resolvForm.errors.resolv_api_key" class="mt-1" />
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button type="submit" class="save-btn" :disabled="resolvForm.processing">{{ resolvForm.processing ? 'Saving...' : 'Save' }}</button>
                                        <button v-if="config?.resolv_api_key_set" type="button" class="save-btn" :disabled="resolvForm.processing" @click="clearResolvKey">Remove key</button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- GitHub -->
                        <div class="settings-card">
                            <h4 class="settings-card-title">GitHub</h4>
                            <p class="settings-card-desc">WatchTowerX reads your organisation through a private GitHub App with read-only permissions. An organisation owner creates and installs the app; you add its details here.</p>
                            <div class="space-y-4">
                                <div class="flex items-center justify-between py-3 border-b border-(--border-secondary)">
                                    <div class="flex-1">
                                        <h5 class="text-sm font-medium text-light">Sync GitHub data</h5>
                                        <p class="text-xs text-muted mt-1">While off, WatchTowerX makes no calls to GitHub. Test connection still works.</p>
                                    </div>
                                    <ToggleSwitch label="Sync GitHub data" :is-active="Boolean(config?.github_integration)" :disabled="isSettingLoading('github_integration')" @toggle="toggleSetting('github_integration')" />
                                </div>
                                <form class="flex flex-col gap-3 py-3" @submit.prevent="saveGitHubConnection">
                                    <div class="github-grid">
                                        <div>
                                            <label for="github-organisation" class="text-sm font-medium text-light">Organisation</label>
                                            <input id="github-organisation" v-model="githubForm.github_organisation" type="text" maxlength="39" placeholder="example-org" class="timeout-input resolv-input mt-2" :disabled="githubForm.processing">
                                            <InputError :message="githubForm.errors.github_organisation" class="mt-1" />
                                        </div>
                                        <div>
                                            <label for="github-app-id" class="text-sm font-medium text-light">App ID</label>
                                            <input id="github-app-id" v-model="githubForm.github_app_id" type="text" inputmode="numeric" placeholder="104729" class="timeout-input resolv-input mt-2 font-mono" :disabled="githubForm.processing">
                                            <InputError :message="githubForm.errors.github_app_id" class="mt-1" />
                                        </div>
                                        <div>
                                            <label for="github-installation-id" class="text-sm font-medium text-light">Installation ID</label>
                                            <input id="github-installation-id" v-model="githubForm.github_installation_id" type="text" inputmode="numeric" placeholder="58213307" class="timeout-input resolv-input mt-2 font-mono" :disabled="githubForm.processing">
                                            <InputError :message="githubForm.errors.github_installation_id" class="mt-1" />
                                        </div>
                                    </div>
                                    <div>
                                        <label for="github-private-key" class="text-sm font-medium text-light">Private key</label>
                                        <p class="text-xs text-muted mt-1">
                                            <template v-if="config?.github_private_key_set">Key uploaded {{ formatDateTime(config.github_private_key_uploaded_at) }} · stored encrypted. Choose a file only to replace it.</template>
                                            <template v-else>The .pem file GitHub gives you when you generate a key for the app. It is never shown again.</template>
                                        </p>
                                        <input id="github-private-key" :key="githubKeyInput" type="file" accept=".pem" class="github-file mt-2" :disabled="githubForm.processing" @change="githubForm.github_private_key = $event.target.files[0] ?? null">
                                        <InputError :message="githubForm.errors.github_private_key" class="mt-1" />
                                    </div>
                                    <div v-if="githubPermissions" class="github-permissions">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">Permissions the installation grants</p>
                                        <ul class="github-permissions__list">
                                            <li v-for="permission in GITHUB_PERMISSIONS" :key="permission.key" class="github-chip" :class="githubPermissions[permission.key] ? 'github-chip--granted' : 'github-chip--missing'">
                                                {{ githubPermissions[permission.key] ? '✓' : 'Missing:' }} {{ permission.label }}
                                            </li>
                                        </ul>
                                        <p class="text-xs text-muted">All read-only. A missing permission hides that column instead of failing the sync.</p>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="submit" class="save-btn" :disabled="githubForm.processing">{{ githubForm.processing ? 'Saving...' : 'Save' }}</button>
                                        <button v-if="config?.github_private_key_set" type="button" class="save-btn" :disabled="githubForm.processing" @click="clearGitHubKey">Remove key</button>
                                        <button type="button" class="save-btn" :disabled="githubTest.running" @click="testGitHubConnection">{{ githubTest.running ? 'Testing...' : 'Test connection' }}</button>
                                        <span v-if="githubTest.message" class="text-sm" :class="githubTest.ok ? 'github-test--ok' : 'github-test--error'" role="status">{{ githubTest.message }}</span>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ── Email Tab ───────────────────────────────────────── -->
                <div v-show="activeTab === 'email'">
                    <div class="space-y-6">

                        <!-- Alert Contacts (with master enable toggle at top) -->
                        <div class="settings-card">
                            <!-- Master enable toggle -->
                            <div v-for="setting in emailNotificationSettings" :key="setting.key" class="flex items-center justify-between pb-4 mb-4 border-b border-(--border-primary)">
                                <div class="flex-1">
                                    <h5 class="text-sm font-medium text-light">{{ setting.title }}</h5>
                                    <p class="text-xs text-muted mt-0.5">{{ setting.description }}</p>
                                </div>
                                <ToggleSwitch :label="setting.title" :is-active="setting.enabled" :disabled="setting.loading" @toggle="toggleSetting(setting.key)" />
                            </div>

                            <!-- Header -->
                            <div class="flex items-center justify-between mb-4">
                                <div>
                                    <h4 class="settings-card-title" style="margin-bottom:0">Alert Contacts</h4>
                                    <p class="text-sm text-muted mt-0.5">These contacts receive alert emails for monitored systems.</p>
                                </div>
                                <button @click="openContactCreate" class="secondary-btn">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                                    Add Contact
                                </button>
                            </div>

                            <!-- Contacts table -->
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-(--surface-subtle) border-b border-(--border-primary)">
                                        <tr>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-muted uppercase tracking-wider">Name</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-muted uppercase tracking-wider">Email</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-muted uppercase tracking-wider">Sites</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-muted uppercase tracking-wider">Active</th>
                                            <th class="px-4 py-3 text-right text-xs font-medium text-muted uppercase tracking-wider">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-(--border-primary)">
                                        <tr v-if="contacts.length === 0">
                                            <td colspan="5" class="px-4 py-8 text-center text-muted text-sm">No contacts yet. Click "Add Contact" to create one.</td>
                                        </tr>
                                        <tr v-for="contact in contacts" :key="contact.id" class="hover:bg-(--surface-subtle) transition-colors">
                                            <td class="px-4 py-3 text-sm text-light font-medium">{{ contact.name }}</td>
                                            <td class="px-4 py-3 text-sm text-muted">{{ contact.email }}</td>
                                            <td class="px-4 py-3">
                                                <div v-if="contact.monitored_systems?.length" class="flex flex-wrap gap-1">
                                                    <span v-for="sys in contact.monitored_systems" :key="sys.id" class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-500/15 text-blue-300 border border-blue-500/25">
                                                        {{ sys.name }}
                                                    </span>
                                                </div>
                                                <span v-else class="text-xs text-muted/50">—</span>
                                            </td>
                                            <td class="px-4 py-3">
                                                <ToggleSwitch :label="`${contact.name} active`" :is-active="contact.is_active" @toggle="toggleContactActive(contact)" />
                                            </td>
                                            <td class="px-4 py-3 text-right">
                                                <div class="flex items-center justify-end gap-1">
                                                    <IconButton type="warning" title="Edit contact" @click="openContactEdit(contact)">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                                    </IconButton>
                                                    <IconButton type="danger" title="Remove contact" @click="destroyContact(contact)">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                                    </IconButton>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Testing divider -->
                        <div class="section-divider">
                            <span class="section-divider-label">Testing</span>
                        </div>

                        <!-- Send Test Email -->
                        <div class="settings-card">
                            <h4 class="settings-card-title">Send Test Email</h4>
                            <p class="settings-card-desc">Send a test email using stub data to verify your mail configuration.</p>

                            <div class="mb-5 bg-yellow-400/10 border border-yellow-400/20 text-yellow-300 px-4 py-3 rounded-lg text-sm">
                                Emails are delivered via <strong>{{ mailer }}</strong> → <strong>{{ mailerHost }}</strong>
                            </div>

                            <!-- Email type selector -->
                            <div class="mb-5">
                                <!-- A choice between buttons, not a field: a labelled group, with the chosen one pressed. -->
                                <p id="hub-email-type-label" class="block text-xs text-muted mb-2">Email type</p>
                                <div class="flex flex-wrap gap-2" role="group" aria-labelledby="hub-email-type-label">
                                    <button v-for="tab in emailTestTabs" :key="tab.key" type="button"
                                        :aria-pressed="activeEmailTestTab === tab.key"
                                        @click="activeEmailTestTab = tab.key"
                                        class="px-3 py-1.5 rounded-lg border text-sm font-medium transition-colors"
                                        :class="activeEmailTestTab === tab.key ? 'border-theme-accent bg-(--surface-subtle) text-light' : 'border-(--border-primary) text-muted hover:text-light hover:bg-(--surface-subtle)'"
                                    >
                                        {{ tab.label }}
                                    </button>
                                </div>
                            </div>

                            <!-- Simple email form -->
                            <div v-if="isSimpleEmailTestTab">
                                <p class="text-muted text-sm mb-4">Sends a <strong class="text-light">{{ currentEmailTestTab?.label }}</strong> using stub data.</p>
                                <form @submit.prevent="submitSimple" class="flex flex-col sm:flex-row gap-3 items-start sm:items-end">
                                    <div class="flex-1">
                                        <label for="hub-test-email-to" class="block text-xs text-muted mb-1">Recipient email</label>
                                        <input id="hub-test-email-to" v-model="simpleForm.to" type="email" class="form-input w-full" placeholder="you@example.com" required />
                                        <InputError class="mt-1" :message="simpleForm.errors.to" />
                                    </div>
                                    <button type="submit" :disabled="simpleForm.processing" class="save-btn shrink-0">{{ simpleForm.processing ? 'Sending...' : 'Send Email' }}</button>
                                </form>
                            </div>

                            <!-- Resource threshold form -->
                            <div v-if="activeEmailTestTab === 'resource-threshold'" class="space-y-5">
                                <div class="flex gap-3 bg-blue-500/10 border border-blue-500/20 rounded-lg px-4 py-3 text-sm text-blue-300">
                                    <svg class="w-4 h-4 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M12 2a10 10 0 110 20A10 10 0 0112 2z" /></svg>
                                    <div class="space-y-1">
                                        <p class="font-medium text-blue-200">How to configure an alert</p>
                                        <ol class="list-decimal list-inside space-y-0.5 text-blue-300/80">
                                            <li>Tick a server to include it in the email.</li>
                                            <li>Enable one or more metrics (CPU / RAM / Disk).</li>
                                            <li>Set <strong class="text-blue-200">Value</strong> to the simulated current reading — it must exceed the threshold to appear as a crossing.</li>
                                            <li>Choose the <strong class="text-blue-200">Threshold</strong> level that was breached (50 / 75 / 90 %).</li>
                                            <li>Enter a recipient address and click <strong class="text-blue-200">Send</strong>.</li>
                                        </ol>
                                    </div>
                                </div>
                                <div class="flex flex-col sm:flex-row gap-3 items-start sm:items-end">
                                    <div class="flex-1">
                                        <label for="hub-resource-email-to" class="block text-xs text-muted mb-1">Recipient email</label>
                                        <input id="hub-resource-email-to" v-model="resourceTo" type="email" class="form-input w-full" placeholder="you@example.com" />
                                        <InputError class="mt-1" :message="resourceErrors.to" />
                                    </div>
                                    <button :disabled="resourceSending || selectedCount === 0" class="save-btn shrink-0" @click="submitResource">
                                        {{ resourceSending ? 'Sending...' : selectedCount === 0 ? 'Select servers below' : `Send to ${selectedCount} server${selectedCount > 1 ? 's' : ''}` }}
                                    </button>
                                </div>
                                <p v-if="resourceErrors.servers" class="text-red-400 text-sm">{{ resourceErrors.servers }}</p>
                                <div v-if="systems.length === 0" class="text-muted text-sm">No monitored systems found.</div>
                                <div v-else class="space-y-3">
                                    <p class="text-muted text-xs uppercase tracking-wide">Select servers and configure metrics to include</p>
                                    <div v-for="system in systems" :key="system.id" class="border border-(--border-primary) rounded-lg overflow-hidden">
                                        <div class="flex items-center gap-3 px-4 py-3 cursor-pointer hover:bg-(--surface-subtle) transition-colors" @click="toggleSystem(system.id)">
                                            <Checkbox :checked="serverState[system.id]?.enabled" :aria-label="`Include ${system.name}`" @click.stop="toggleSystem(system.id)" />
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-medium text-light truncate">{{ system.name }}</p>
                                                <p v-if="system.url" class="text-xs text-muted truncate">{{ system.url }}</p>
                                            </div>
                                            <span v-if="serverState[system.id]?.enabled" class="text-xs text-theme-accent">{{ activeMetricCount(system.id) }} metric{{ activeMetricCount(system.id) !== 1 ? 's' : '' }} selected</span>
                                            <svg class="w-4 h-4 text-muted transition-transform" :class="serverState[system.id]?.enabled ? 'rotate-90' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                                        </div>
                                        <div v-if="serverState[system.id]?.enabled" class="border-t border-(--border-primary) divide-y divide-(--border-secondary)">
                                            <div v-for="metric in metrics" :key="metric.key" class="flex flex-wrap items-center gap-3 px-4 py-3">
                                                <label class="flex items-center gap-2 min-w-[110px] cursor-pointer">
                                                    <Checkbox v-model:checked="serverState[system.id].metrics[metric.key].enabled" />
                                                    <span class="text-sm text-light">{{ metric.label }}</span>
                                                </label>
                                                <template v-if="serverState[system.id].metrics[metric.key].enabled">
                                                    <div class="flex items-center gap-1">
                                                        <span class="text-xs text-muted">Value</span>
                                                        <input type="number" v-model.number="serverState[system.id].metrics[metric.key].value" min="0" max="100" step="0.1" class="w-20 rounded-sm border text-sm px-2 py-1 focus:outline-hidden" style="background: var(--bg-card); color: var(--text-primary); border-color: var(--btn-default-border);" />
                                                        <span class="text-xs text-muted">%</span>
                                                    </div>
                                                    <div class="flex items-center gap-1">
                                                        <span class="text-xs text-muted">Threshold</span>
                                                        <select v-model.number="serverState[system.id].metrics[metric.key].threshold" class="rounded-sm border text-sm px-2 py-1 focus:outline-hidden" style="background: var(--bg-card); color: var(--text-primary); border-color: var(--btn-default-border);">
                                                            <option :value="50">50%</option>
                                                            <option :value="75">75%</option>
                                                            <option :value="90">90%</option>
                                                        </select>
                                                    </div>
                                                    <span class="text-xs px-2 py-0.5 rounded-sm font-medium" :class="serverState[system.id].metrics[metric.key].threshold >= 90 ? 'bg-red-500/20 text-red-400' : serverState[system.id].metrics[metric.key].threshold >= 75 ? 'bg-yellow-500/20 text-yellow-400' : 'bg-blue-500/20 text-blue-400'">
                                                        {{ serverState[system.id].metrics[metric.key].threshold >= 90 ? 'Critical' : serverState[system.id].metrics[metric.key].threshold >= 75 ? 'Warning' : 'Low' }}
                                                    </span>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- ── Telegram Tab ────────────────────────────────────── -->
                <div v-show="activeTab === 'telegram'">
                    <div class="space-y-6">

                        <!-- Notifications toggles -->
                        <div v-if="telegramSettings.length || telegramNotificationSettings.length" class="settings-card">
                            <h4 class="settings-card-title">Notifications</h4>
                            <p class="settings-card-desc">Control when and how Telegram alerts are sent</p>
                            <div class="space-y-4">
                                <div v-for="setting in [...telegramNotificationSettings, ...telegramSettings]" :key="setting.key" class="flex items-center justify-between py-3 border-b border-(--border-secondary) last:border-b-0">
                                    <div class="flex-1">
                                        <h5 class="text-sm font-medium text-light">{{ setting.title }}</h5>
                                        <p class="text-xs text-muted mt-1">{{ setting.description }}</p>
                                    </div>
                                    <ToggleSwitch :label="setting.title" :is-active="setting.enabled" :disabled="setting.loading" @toggle="toggleSetting(setting.key)" />
                                </div>
                            </div>
                        </div>

                        <!-- Bot Configurations -->
                        <div class="settings-card">
                            <div class="flex items-center justify-between mb-4">
                                <div>
                                    <h4 class="settings-card-title" style="margin-bottom:0">Bot Configurations</h4>
                                    <p class="text-sm text-muted mt-0.5">Configure multiple Telegram bots for different services</p>
                                </div>
                                <button v-if="$page.props.auth.user.can?.manageTelegramSettings" @click="openCreateForm" class="secondary-btn">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                                    Add Bot
                                </button>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-(--surface-subtle) border-b border-(--border-primary)">
                                        <tr>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-muted uppercase tracking-wider">Configuration</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-muted uppercase tracking-wider">Chat ID</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-muted uppercase tracking-wider">Active</th>
                                            <th class="px-4 py-3 text-right text-xs font-medium text-muted uppercase tracking-wider">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-(--border-primary)">
                                        <tr v-if="localTelegramConfigs.length === 0">
                                            <td colspan="4" class="px-4 py-12 text-center">
                                                <div class="text-muted">
                                                    <svg class="mx-auto h-10 w-10 mb-3 opacity-40" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>
                                                    <p class="text-sm font-medium text-light">No Telegram configurations</p>
                                                    <p class="text-sm mt-1">Get started by adding your first bot configuration.</p>
                                                </div>
                                            </td>
                                        </tr>
                                        <tr v-for="cfg in localTelegramConfigs" :key="cfg.name" class="hover:bg-(--surface-subtle) transition-colors">
                                            <td class="px-4 py-3">
                                                <p class="text-sm font-medium text-light">{{ cfg.name }}</p>
                                                <p v-if="cfg.description" class="text-xs text-muted mt-0.5">{{ cfg.description }}</p>
                                            </td>
                                            <td class="px-4 py-3 text-sm text-muted">{{ cfg.chat_id }}</td>
                                            <td class="px-4 py-3">
                                                <ToggleSwitch :label="`${cfg.name} channel active`" :is-active="cfg.is_active" :disabled="cfg._toggling || !$page.props.auth.user.can?.manageTelegramSettings" @toggle="toggleTelegramConfig(cfg)" />
                                            </td>
                                            <td class="px-4 py-3 text-right">
                                                <div class="flex items-center justify-end gap-1">
                                                    <IconButton v-if="$page.props.auth.user.can?.manageTelegramSettings" type="warning" title="Edit" @click="openEditForm(cfg)">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                                    </IconButton>
                                                    <IconButton v-if="$page.props.auth.user.can?.manageTelegramSettings" type="danger" title="Delete" @click="deleteTelegramConfig(cfg)">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                                    </IconButton>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Testing divider -->
                        <div class="section-divider">
                            <span class="section-divider-label">Testing</span>
                        </div>

                        <!-- Send Test Notification -->
                        <div class="settings-card">
                            <h4 class="settings-card-title">Send Test Notification</h4>
                            <p class="settings-card-desc">Send a test message to verify a bot configuration is working.</p>

                            <div v-if="localTelegramConfigs.length === 0" class="text-muted text-sm text-center py-6">
                                Add a bot configuration above before sending a test notification.
                            </div>

                            <template v-else>
                                <!-- Config selector -->
                                <div class="space-y-2 mb-5">
                                    <p class="text-muted text-xs uppercase tracking-wide">Select a bot</p>
                                    <div v-for="cfg in localTelegramConfigs" :key="cfg.name"
                                        class="flex items-center gap-3 px-4 py-3 rounded-lg border transition-colors cursor-pointer"
                                        :class="tgTestForm.config_name === cfg.name && cfg.is_active
                                            ? 'border-theme-accent bg-(--surface-subtle)'
                                            : 'border-(--border-primary) hover:bg-(--surface-subtle)'"
                                        @click="cfg.is_active ? tgTestForm.config_name = cfg.name : null"
                                    >
                                        <input type="radio" :value="cfg.name" v-model="tgTestForm.config_name" :disabled="!cfg.is_active" class="text-primary focus:ring-primary border-(--btn-default-border) bg-dark-card" />
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center gap-2">
                                                <span class="text-sm font-medium text-light">{{ cfg.name }}</span>
                                                <span class="text-xs px-1.5 py-0.5 rounded-sm font-medium" :class="cfg.is_active ? 'bg-green-500/20 text-green-400' : 'bg-(--surface-strong) text-muted'">{{ cfg.is_active ? 'Active' : 'Inactive' }}</span>
                                            </div>
                                            <p v-if="cfg.description" class="text-xs text-muted mt-0.5">{{ cfg.description }}</p>
                                            <p class="text-xs text-muted mt-0.5">Chat ID: {{ cfg.chat_id }}</p>
                                        </div>
                                    </div>
                                </div>

                                <!-- Message type -->
                                <div class="space-y-2 mb-5">
                                    <p class="text-muted text-xs uppercase tracking-wide">Message type</p>
                                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                        <button v-for="mt in tgMessageTypes" :key="mt.key" type="button" @click="tgTestForm.message_type = mt.key"
                                            class="px-3 py-2 rounded-lg border text-sm transition-colors text-left"
                                            :class="tgTestForm.message_type === mt.key ? 'border-theme-accent bg-(--surface-subtle) text-light' : 'border-(--border-primary) text-muted hover:text-light hover:bg-(--surface-subtle)'"
                                        >
                                            <span class="block text-base leading-none mb-1">{{ mt.icon }}</span>
                                            {{ mt.label }}
                                        </button>
                                    </div>
                                </div>

                                <!-- Custom message textarea -->
                                <div v-if="tgTestForm.message_type === 'custom'" class="space-y-1 mb-5">
                                    <label for="hub-tg-custom-message" class="block text-xs text-muted">Custom message (plain text)</label>
                                    <textarea id="hub-tg-custom-message" v-model="tgTestForm.custom_message" rows="4" placeholder="Enter your message here…" class="w-full rounded-lg border text-sm px-3 py-2 focus:outline-hidden resize-none" style="background: var(--bg-card); color: var(--text-primary); border-color: var(--btn-default-border);"></textarea>
                                    <p class="text-xs text-muted">Plain text only — special characters are sent as-is.</p>
                                    <InputError :message="tgTestForm.errors.custom_message" />
                                </div>

                                <p v-if="tgTestForm.errors.config_name" class="text-red-400 text-xs mb-3">{{ tgTestForm.errors.config_name }}</p>
                                <p v-if="tgTestForm.errors.message_type" class="text-red-400 text-xs mb-3">{{ tgTestForm.errors.message_type }}</p>

                                <div class="flex justify-end">
                                    <button :disabled="tgTestForm.processing || !tgTestForm.config_name" class="save-btn" @click="submitTelegramTest">
                                        {{ tgTestForm.processing ? 'Sending...' : 'Send Notification' }}
                                    </button>
                                </div>
                            </template>
                        </div>

                    </div>
                </div>

                <!-- ── Scheduled Tasks Tab ─────────────────────────────── -->
                <div v-show="activeTab === 'scheduled-tasks'">
                    <div class="space-y-6">

                        <!-- Tasks card: toolbar + table in one -->
                        <div class="settings-card p-0! overflow-hidden">
                            <!-- Toolbar -->
                            <div class="flex flex-col sm:flex-row gap-3 items-start sm:items-center justify-between px-4 py-3 border-b border-(--border-primary)">
                                <div class="flex flex-1 gap-3 items-center">
                                    <div class="relative flex-1 max-w-xs">
                                        <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-muted pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                                        <input v-model="taskSearch" type="text" placeholder="Search tasks…" aria-label="Search tasks" class="form-input pl-9 w-full" />
                                    </div>
                                    <label class="flex items-center gap-2 text-sm text-muted cursor-pointer select-none whitespace-nowrap">
                                        <Checkbox v-model:checked="taskShowDeleted" />
                                        Show deleted
                                    </label>
                                    <span class="text-xs text-muted hidden sm:inline">{{ filteredTasks.length }} of {{ tasks.length }}</span>
                                </div>
                                <button @click="openTaskCreate" class="secondary-btn shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                                    Add Task
                                </button>
                            </div>

                            <!-- Table -->
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-(--surface-subtle) border-b border-(--border-primary)">
                                        <tr>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-muted uppercase tracking-wider">Task</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-muted uppercase tracking-wider">Schedule</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-muted uppercase tracking-wider">Status</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-muted uppercase tracking-wider">Enabled</th>
                                            <th class="px-4 py-3 text-right text-xs font-medium text-muted uppercase tracking-wider">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-(--border-primary)">
                                        <tr v-if="filteredTasks.length === 0">
                                            <td colspan="5" class="px-4 py-12 text-center">
                                                <div class="text-muted">
                                                    <svg class="mx-auto h-10 w-10 mb-3 opacity-40" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                                    <p class="text-sm font-medium text-light">{{ taskSearch ? 'No tasks match your search.' : 'No scheduled tasks yet.' }}</p>
                                                    <p v-if="!taskSearch" class="text-sm mt-1">Click "Add Task" to create your first scheduled task.</p>
                                                </div>
                                            </td>
                                        </tr>
                                        <tr v-for="task in filteredTasks" :key="task.id"
                                            class="hover:bg-(--surface-subtle) transition-colors"
                                            :class="{ 'opacity-60': task.deleted_at }"
                                        >
                                            <td class="px-4 py-3">
                                                <p class="text-sm font-medium text-light" :class="{ 'line-through': task.deleted_at }">
                                                    {{ task.task_name }}
                                                    <span v-if="task.deleted_at" class="ml-2 inline-flex px-1.5 py-0.5 text-xs font-medium rounded-full bg-red-400/10 text-red-400 border border-red-400/20">Deleted</span>
                                                </p>
                                                <p class="text-xs text-muted font-mono mt-0.5">{{ task.command }}</p>
                                            </td>
                                            <td class="px-4 py-3">
                                                <span class="text-sm text-light font-mono">{{ task.cron_expression }}</span>
                                            </td>
                                            <td class="px-4 py-3">
                                                <span class="inline-flex px-2 py-0.5 text-xs font-medium rounded-full border"
                                                    :class="task.is_enabled ? 'bg-green-400/10 text-green-400 border-green-400/20' : 'bg-red-400/10 text-red-400 border-red-400/20'"
                                                >{{ task.is_enabled ? 'Enabled' : 'Disabled' }}</span>
                                            </td>
                                            <td class="px-4 py-3">
                                                <ToggleSwitch :label="`${task.task_name} enabled`"
                                                    v-if="!task.deleted_at"
                                                    :is-active="task.is_enabled"
                                                    @toggle="toggleTask(task)"
                                                />
                                                <span v-else class="text-muted text-sm">—</span>
                                            </td>
                                            <td class="px-4 py-3 text-right">
                                                <div class="flex items-center justify-end gap-1">
                                                    <IconButton v-if="!task.deleted_at" type="success" title="Execute now" @click="executeTask(task)" :disabled="taskExecuting === task.id">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v18l15-9-15-9z" /></svg>
                                                    </IconButton>
                                                    <IconButton v-if="!task.deleted_at" type="warning" title="Edit" @click="openTaskEdit(task)">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                                    </IconButton>
                                                    <IconButton v-if="task.deleted_at" type="success" title="Restore" @click="restoreTask(task)">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                                                    </IconButton>
                                                    <IconButton v-if="!task.deleted_at" type="danger" title="Delete" @click="deleteTask(task)">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                                    </IconButton>
                                                    <IconButton v-if="task.deleted_at" type="danger" title="Permanently delete" @click="forceDeleteTask(task)">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16M10 11v6M14 11v6" /></svg>
                                                    </IconButton>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- ── Email Monitors Tab ─────────────────────────────────── -->
                <div v-show="activeTab === 'email-mailboxes'">
                    <div class="settings-card">
                        <div class="flex items-center justify-between mb-3">
                            <div>
                                <h4 class="settings-card-title">Email Mailboxes</h4>
                                <p class="settings-card-desc">Configure IMAP mailboxes and dynamic routing rules with field extraction</p>
                            </div>
                            <Link :href="route('settings.email-mailboxes.index')" class="save-btn inline-flex items-center gap-2">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                                Manage Email Mailboxes
                            </Link>
                        </div>
                        <p class="text-sm text-muted">
                            Email monitoring is now fully database-driven. Add IMAP mailboxes and configure routing rules with per-rule field extractions (XPath, regex, CSS selector) to route email content to Telegram channels — no code changes required.
                        </p>
                        <ul class="mt-4 space-y-1 text-sm text-muted list-disc list-inside">
                            <li>Multiple IMAP mailboxes, each independently active/inactive</li>
                            <li>Per-mailbox routing rules with subject, sender, and regex matching</li>
                            <li>Field extractions: XPath (HTML tables), regex, CSS selectors, full text, first link</li>
                            <li>Message templates with <code class="text-light">{field_name}</code> placeholders</li>
                            <li>Per-rule Telegram channel selection</li>
                            <li>Single command: <code class="text-light">email:monitor-mailboxes</code></li>
                        </ul>
                    </div>
                </div>

                </div><!-- end scrollable section content -->
            </div>
        </div>
    </AuthenticatedLayout>

    <!-- ── Contact slide-over ────────────────────────────────────────────── -->
    <Transition
        enter-active-class="transition-opacity duration-200"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition-opacity duration-200"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
    >
        <div v-if="contactFormMode" @click="closeContactForm" class="fixed inset-0 bg-black/50 z-40" />
    </Transition>

    <Transition
        enter-active-class="transition-transform duration-200 ease-out"
        enter-from-class="translate-x-full"
        enter-to-class="translate-x-0"
        leave-active-class="transition-transform duration-200 ease-in"
        leave-from-class="translate-x-0"
        leave-to-class="translate-x-full"
    >
        <div v-if="contactFormMode" ref="contactPanel" role="dialog" aria-modal="true" aria-labelledby="hub-contact-panel-title" class="fixed inset-y-0 right-0 w-full sm:w-[420px] z-50 flex flex-col" style="background: var(--bg-card); border-left: 1px solid var(--border-primary);">
            <!-- Header -->
            <div class="flex items-center justify-between px-6 py-4 border-b border-(--border-primary)">
                <div>
                    <h3 id="hub-contact-panel-title" class="text-base font-semibold text-light">{{ contactFormMode === 'create' ? 'New Contact' : 'Edit Contact' }}</h3>
                    <p class="text-xs text-muted mt-0.5">{{ contactFormMode === 'create' ? 'Add a new alert contact' : `Editing: ${editingContact?.name}` }}</p>
                </div>
                <button @click="closeContactForm" aria-label="Close contact form" class="p-1.5 rounded-sm text-muted hover:text-light hover:bg-(--surface-strong) transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>

            <!-- Body -->
            <div class="flex-1 overflow-y-auto px-6 py-5 space-y-5">
                <div>
                    <label for="hub-contact-name" class="block text-sm font-medium text-light mb-1">Full Name <span class="text-red-400">*</span></label>
                    <input id="hub-contact-name" v-model="contactForm.name" type="text" placeholder="e.g. Jane Smith" class="form-input w-full" required />
                    <InputError class="mt-1" :message="contactForm.errors.name" />
                </div>

                <div>
                    <label for="hub-contact-email" class="block text-sm font-medium text-light mb-1">Email Address <span class="text-red-400">*</span></label>
                    <input id="hub-contact-email" v-model="contactForm.email" type="email" placeholder="jane@example.com" class="form-input w-full" required />
                    <InputError class="mt-1" :message="contactForm.errors.email" />
                </div>

                <div>
                    <label for="hub-contact-sites" class="block text-sm font-medium text-light mb-1">Assign to Sites</label>
                    <MultiSelectCombobox input-id="hub-contact-sites"
                        v-model="contactForm.monitored_system_ids"
                        :options="systems"
                    />
                    <p class="text-xs text-muted mt-1">Leave empty to make this a global contact (receives alerts for all systems).</p>
                    <InputError class="mt-1" :message="contactForm.errors.monitored_system_ids" />
                </div>

                <div class="flex items-center justify-between py-3 border border-(--border-primary) rounded-lg px-4">
                    <div>
                        <p class="text-sm font-medium text-light">Active</p>
                        <p class="text-xs text-muted mt-0.5">{{ contactForm.is_active ? 'Contact will receive alert emails.' : 'Contact is disabled and will not receive emails.' }}</p>
                    </div>
                    <ToggleSwitch label="Contact active" :is-active="contactForm.is_active" @toggle="contactForm.is_active = !contactForm.is_active" />
                </div>
            </div>

            <!-- Footer -->
            <div class="px-6 py-4 border-t border-(--border-primary) flex justify-end gap-3">
                <button @click="closeContactForm" class="cancel-btn">Cancel</button>
                <button @click="submitContactForm" :disabled="contactForm.processing" class="save-btn">
                    {{ contactForm.processing ? 'Saving...' : contactFormMode === 'create' ? 'Add Contact' : 'Save Changes' }}
                </button>
            </div>
        </div>
    </Transition>

    <!-- ── Telegram slide-over ──────────────────────────────────────────── -->
    <Transition
        enter-active-class="transition-opacity duration-200"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition-opacity duration-200"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
    >
        <div v-if="telegramFormMode" @click="closeTelegramForm" class="fixed inset-0 bg-black/50 z-40" />
    </Transition>

    <Transition
        enter-active-class="transition-transform duration-200 ease-out"
        enter-from-class="translate-x-full"
        enter-to-class="translate-x-0"
        leave-active-class="transition-transform duration-200 ease-in"
        leave-from-class="translate-x-0"
        leave-to-class="translate-x-full"
    >
        <div v-if="telegramFormMode" ref="telegramPanel" role="dialog" aria-modal="true" aria-labelledby="hub-telegram-panel-title" class="fixed inset-y-0 right-0 w-full sm:w-[480px] z-50 flex flex-col" style="background: var(--bg-card); border-left: 1px solid var(--border-primary);">
            <!-- Header -->
            <div class="flex items-center justify-between px-6 py-4 border-b border-(--border-primary)">
                <div>
                    <h3 id="hub-telegram-panel-title" class="text-base font-semibold text-light">{{ telegramFormMode === 'create' ? 'New Configuration' : 'Edit Configuration' }}</h3>
                    <p class="text-xs text-muted mt-0.5">{{ telegramFormMode === 'create' ? 'Add a new Telegram bot' : `Editing: ${editingConfig?.name}` }}</p>
                </div>
                <button @click="closeTelegramForm" aria-label="Close Telegram channel form" class="p-1.5 rounded-sm text-muted hover:text-light hover:bg-(--surface-strong) transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>

            <!-- Body -->
            <div class="flex-1 overflow-y-auto px-6 py-5 space-y-5">
                <p v-if="telegramFormErrors.general" class="text-red-400 text-sm bg-red-400/10 border border-red-400/20 px-3 py-2 rounded-lg">{{ telegramFormErrors.general }}</p>

                <!-- Name (create only) -->
                <div v-if="telegramFormMode === 'create'">
                    <label for="hub-telegram-name" class="block text-sm font-medium text-light mb-1">Configuration Name <span class="text-red-400">*</span></label>
                    <input id="hub-telegram-name" v-model="telegramForm.name" type="text" placeholder="e.g. support-bot" class="form-input w-full" />
                    <p class="text-xs text-muted mt-1">Unique identifier — cannot be changed after creation.</p>
                    <InputError class="mt-1" :message="telegramFormErrors.name" />
                </div>
                <div v-else>
                    <p class="block text-sm font-medium text-light mb-1">Configuration Name</p>
                    <div class="form-input w-full opacity-60 cursor-not-allowed">{{ editingConfig?.name }}</div>
                    <p class="text-xs text-muted mt-1">Name cannot be changed.</p>
                </div>

                <!-- Active status -->
                <div class="flex items-center justify-between py-3 border border-(--border-primary) rounded-lg px-4">
                    <div>
                        <p class="text-sm font-medium text-light">Active</p>
                        <p class="text-xs text-muted mt-0.5">{{ telegramForm.is_active ? 'This config will be used for sending notifications.' : 'This config is disabled and will not send messages.' }}</p>
                    </div>
                    <ToggleSwitch label="Channel active" :is-active="telegramForm.is_active" @toggle="telegramForm.is_active = !telegramForm.is_active" />
                </div>

                <!-- Bot Token -->
                <div>
                    <label for="hub-telegram-bot-token" class="block text-sm font-medium text-light mb-1">Bot Token <span class="text-red-400">*</span></label>
                    <input id="hub-telegram-bot-token" v-model="telegramForm.bot_token" type="password" :placeholder="telegramFormMode === 'edit' ? 'Enter new token to update (leave blank to keep current)' : 'Enter bot token from @BotFather…'" class="form-input w-full" :required="telegramFormMode === 'create'" />
                    <p class="text-xs text-muted mt-1">Encrypted at rest. {{ telegramFormMode === 'edit' ? 'Leave blank to keep the existing token.' : '' }}</p>
                    <InputError class="mt-1" :message="telegramFormErrors.bot_token" />
                </div>

                <!-- Chat ID -->
                <div>
                    <label for="hub-telegram-chat-id" class="block text-sm font-medium text-light mb-1">Chat ID <span class="text-red-400">*</span></label>
                    <input id="hub-telegram-chat-id" v-model="telegramForm.chat_id" type="text" placeholder="e.g. -1001234567890" class="form-input w-full" required />
                    <p class="text-xs text-muted mt-1">The chat, group, or channel ID where messages are delivered.</p>
                    <InputError class="mt-1" :message="telegramFormErrors.chat_id" />
                </div>

                <!-- Description -->
                <div>
                    <label for="hub-telegram-description" class="block text-sm font-medium text-light mb-1">Description</label>
                    <input id="hub-telegram-description" v-model="telegramForm.description" type="text" placeholder="Optional — e.g. Production alerts channel" class="form-input w-full" />
                    <InputError class="mt-1" :message="telegramFormErrors.description" />
                </div>
            </div>

            <!-- Footer -->
            <div class="px-6 py-4 border-t border-(--border-primary) flex justify-end gap-3">
                <button @click="closeTelegramForm" class="cancel-btn">Cancel</button>
                <button @click="submitTelegramForm" :disabled="telegramFormSaving" class="save-btn">
                    {{ telegramFormSaving ? 'Saving...' : telegramFormMode === 'create' ? 'Create Configuration' : 'Update Configuration' }}
                </button>
            </div>
        </div>
    </Transition>

    <!-- ── Scheduled Task slide-over ───────────────────────────────────────── -->
    <Transition
        enter-active-class="transition-opacity duration-200"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition-opacity duration-200"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
    >
        <div v-if="taskFormMode" @click="closeTaskForm" class="fixed inset-0 bg-black/50 z-40" />
    </Transition>

    <Transition
        enter-active-class="transition-transform duration-200 ease-out"
        enter-from-class="translate-x-full"
        enter-to-class="translate-x-0"
        leave-active-class="transition-transform duration-200 ease-in"
        leave-from-class="translate-x-0"
        leave-to-class="translate-x-full"
    >
        <div v-if="taskFormMode" ref="taskPanel" role="dialog" aria-modal="true" aria-labelledby="hub-task-panel-title" class="fixed inset-y-0 right-0 w-full sm:w-[540px] z-50 flex flex-col" style="background: var(--bg-card); border-left: 1px solid var(--border-primary);">
            <!-- Header -->
            <div class="flex items-center justify-between px-6 py-4 border-b border-(--border-primary)">
                <div>
                    <h3 id="hub-task-panel-title" class="text-base font-semibold text-light">{{ taskFormMode === 'create' ? 'New Scheduled Task' : 'Edit Task' }}</h3>
                    <p class="text-xs text-muted mt-0.5">{{ taskFormMode === 'create' ? 'Schedule a new artisan command' : `Editing: ${editingTask?.task_name}` }}</p>
                </div>
                <button @click="closeTaskForm" aria-label="Close task form" class="p-1.5 rounded-sm text-muted hover:text-light hover:bg-(--surface-strong) transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>

            <!-- Body -->
            <div class="flex-1 overflow-y-auto px-6 py-5 space-y-5">

                <!-- Task name -->
                <div>
                    <label for="hub-task-name" class="block text-sm font-medium text-light mb-1">Task Name <span class="text-red-400">*</span></label>
                    <input id="hub-task-name" v-model="taskForm.task_name" type="text" placeholder="e.g. Monitor URLs" class="form-input w-full" required />
                    <InputError class="mt-1" :message="taskForm.errors.task_name" />
                </div>

                <!-- Command -->
                <div>
                    <label for="hub-task-command" class="block text-sm font-medium text-light mb-1">Artisan Command <span class="text-red-400">*</span></label>
                    <select id="hub-task-command" v-model="taskForm.command" class="form-input w-full font-mono" required>
                        <option value="" disabled>Select a command…</option>
                        <!-- An existing task's command that has since left the allowlist stays visible, but can't be re-saved. -->
                        <option v-if="taskForm.command && !allowedCommands.includes(taskForm.command)" :value="taskForm.command" disabled>
                            {{ taskForm.command }} (no longer allowed)
                        </option>
                        <option v-for="cmd in allowedCommands" :key="cmd" :value="cmd">{{ cmd }}</option>
                    </select>
                    <p class="text-xs text-muted mt-1">Only approved Artisan commands can be scheduled.</p>
                    <InputError class="mt-1" :message="taskForm.errors.command" />
                </div>

                <!-- Cron expression -->
                <div>
                    <label for="hub-task-cron" class="block text-sm font-medium text-light mb-1">Cron Expression <span class="text-red-400">*</span></label>
                    <input id="hub-task-cron" v-model="taskForm.cron_expression" type="text" placeholder="*/5 * * * *" class="form-input w-full font-mono" required />
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button v-for="ex in cronExamples" :key="ex.expression" type="button"
                            @click="taskForm.cron_expression = ex.expression"
                            class="flex items-center gap-1.5 px-2 py-1 rounded-sm border text-xs transition-colors"
                            :class="taskForm.cron_expression === ex.expression ? 'border-theme-accent bg-(--surface-subtle) text-green-300' : 'border-(--border-primary) text-muted hover:text-light hover:bg-(--surface-subtle)'"
                        >
                            <code>{{ ex.expression }}</code>
                            <span class="text-muted">{{ ex.description }}</span>
                        </button>
                    </div>
                    <InputError class="mt-1" :message="taskForm.errors.cron_expression" />
                </div>

                <!-- Enabled toggle -->
                <div class="flex items-center justify-between py-3 border border-(--border-primary) rounded-lg px-4">
                    <div>
                        <p class="text-sm font-medium text-light">Enabled</p>
                        <p class="text-xs text-muted mt-0.5">{{ taskForm.is_enabled ? 'Task will run on schedule.' : 'Task is paused and will not run.' }}</p>
                    </div>
                    <ToggleSwitch label="Task enabled" :is-active="taskForm.is_enabled" @toggle="taskForm.is_enabled = !taskForm.is_enabled" />
                </div>

                <!-- Options -->
                <div class="space-y-3">
                    <p class="text-sm font-medium text-light">Task Options</p>
                    <label class="flex items-start gap-3 cursor-pointer">
                        <Checkbox v-model:checked="taskForm.options.withoutOverlapping" class="mt-0.5" />
                        <div>
                            <p class="text-sm text-light">Prevent overlapping</p>
                            <p class="text-xs text-muted">Skip execution if a previous run is still active.</p>
                        </div>
                    </label>
                    <label class="flex items-start gap-3 cursor-pointer">
                        <Checkbox v-model:checked="taskForm.options.runInBackground" class="mt-0.5" />
                        <div>
                            <p class="text-sm text-light">Run in background</p>
                            <p class="text-xs text-muted">Allow other tasks to run concurrently.</p>
                        </div>
                    </label>
                    <div>
                        <label for="hub-task-log-file" class="block text-sm font-medium text-light mb-1">Output log file (optional)</label>
                        <input id="hub-task-log-file" v-model="taskForm.options.appendOutputTo" type="text" placeholder="storage/logs/task.log" class="form-input w-full font-mono" />
                        <p class="text-xs text-muted mt-1">Relative path from project root.</p>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-6 py-4 border-t border-(--border-primary) flex justify-end gap-3">
                <button @click="closeTaskForm" class="cancel-btn">Cancel</button>
                <button @click="submitTaskForm" :disabled="taskForm.processing" class="save-btn">
                    {{ taskForm.processing ? 'Saving...' : taskFormMode === 'create' ? 'Create Task' : 'Update Task' }}
                </button>
            </div>
        </div>
    </Transition>

    <!-- ── Execute output modal ─────────────────────────────────────────────── -->
    <Transition
        enter-active-class="transition-opacity duration-200"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition-opacity duration-200"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
    >
        <div v-if="showExecuteModal" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
            <div ref="executePanel" role="dialog" aria-modal="true" aria-labelledby="hub-task-output-title" class="w-full max-w-xl rounded-xl border border-(--border-primary) flex flex-col max-h-[80vh]" style="background: var(--bg-card);">
                <!-- Header -->
                <div class="flex items-center justify-between px-5 py-4 border-b border-(--border-primary)">
                    <div>
                        <h3 id="hub-task-output-title" class="text-base font-semibold text-light">Task Output</h3>
                        <p class="text-xs text-muted mt-0.5">{{ executeTaskTitle }}</p>
                    </div>
                    <button @click="closeExecuteModal" aria-label="Close task output" class="p-1.5 rounded-sm text-muted hover:text-light hover:bg-(--surface-strong) transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>
                <!-- Body -->
                <div class="flex-1 overflow-auto px-5 py-4">
                    <div v-if="!executeOutput && executeForm.processing" class="text-muted text-center py-8">
                        <svg class="animate-spin mx-auto h-8 w-8 mb-3 text-green-400/60" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z" />
                        </svg>
                        Running task…
                    </div>
                    <template v-else>
                        <div class="flex items-center gap-2 mb-3">
                            <span class="inline-flex px-2 py-0.5 text-xs font-medium rounded-full border"
                                :class="executeSuccess ? 'bg-green-400/10 text-green-400 border-green-400/20' : 'bg-red-400/10 text-red-400 border-red-400/20'"
                            >{{ executeSuccess ? 'Success' : 'Failed' }}</span>
                        </div>
                        <pre class="text-xs font-mono text-light bg-black/30 border border-(--border-primary) rounded-lg p-4 overflow-auto whitespace-pre-wrap max-h-64">{{ executeOutput }}</pre>
                    </template>
                </div>
                <!-- Footer -->
                <div class="px-5 py-4 border-t border-(--border-primary) flex justify-end">
                    <button @click="closeExecuteModal" class="save-btn">Close</button>
                </div>
            </div>
        </div>
    </Transition>
</template>

<script setup>
import { ref, computed, reactive, onMounted, onUnmounted } from 'vue';
import { Head, router, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Checkbox from '@/Components/Checkbox.vue';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';
import InputError from '@/Components/InputError.vue';
import IconButton from '@/Components/IconButton.vue';
import MultiSelectCombobox from '@/Components/MultiSelectCombobox.vue';
import SettingsNav from '@/Components/SettingsNav.vue';
import EnvironmentAlertPolicies from '@/Components/Settings/EnvironmentAlertPolicies.vue';
import { useAppConfig } from '@/composables/useAppConfig.js';
import { useTheme } from '@/composables/useTheme.js';
import { useConfirm } from '@/composables/useConfirm.js';
import { useDialogFocus } from '@/composables/useDialogFocus.js';
import { useDateTime } from '@/composables/useDateTime.js';

const props = defineProps({
    initialTab:      { type: String,  default: 'general' },
    contacts:        { type: Array,   default: () => [] },
    systems:         { type: Array,   default: () => [] },
    mailer:          { type: String,  default: '' },
    mailerHost:      { type: String,  default: '' },
    telegramConfigs: { type: Array,   default: () => [] },
    environmentAlertPolicies: { type: Array, default: () => [] },
    tasks:           { type: Array,   default: () => [] },
    allowedCommands: { type: Array,   default: () => [] },
    taskOutput:      { type: String,  default: null },
    taskSuccess:     { type: Boolean, default: null },
    taskName:        { type: String,  default: null },
});

// ── Sections ─────────────────────────────────────────────────────────────────

// The sections SettingsNav can open in place (also accepted as ?tab=).
const VALID_TABS = ['general', 'email', 'telegram', 'scheduled-tasks', 'email-mailboxes'];
const activeTab = ref(props.initialTab && VALID_TABS.includes(props.initialTab) ? props.initialTab : 'general');

const setTab = (id) => {
    activeTab.value = id;
    const url = new URL(window.location.href);
    url.searchParams.set('tab', id);
    window.history.replaceState({}, '', url.toString());
};

onMounted(() => {
    const tab = new URLSearchParams(window.location.search).get('tab');
    if (tab && VALID_TABS.includes(tab)) activeTab.value = tab;
    document.documentElement.style.overflowY = 'hidden';
});

onUnmounted(() => {
    document.documentElement.style.overflowY = '';
});

// ── App config & theme ───────────────────────────────────────────────────────

const { config, configMeta, getConfig } = useAppConfig();
const { confirm } = useConfirm();

const {
    currentTheme, themeOptions, resolvedTheme,
    isUpdating: isThemeUpdating, currentThemeOption, updateTheme,
} = useTheme();

// ── Settings toggles ─────────────────────────────────────────────────────────

const settingsRoutes = {
    'send_monitored_site_email':         'settings.toggle-email',
    'send_monitored_site_notifications': 'settings.toggle-notifications',
    'telegram_disabled':                 'settings.toggle-generic',
    'resolv_integration':                'settings.toggle-generic',
    'github_integration':                'settings.toggle-generic',
    'ops_board_sounds':                  'settings.toggle-generic',
};

const loadingStates = reactive(
    Object.keys(config.value || {}).reduce((acc, key) => { acc[key] = false; return acc; }, {})
);
const localConfig = reactive({ ...(config.value || {}) });

const isSettingLoading = (key) => loadingStates[key] || false;

const toggleSetting = (configKey) => {
    if (!settingsRoutes[configKey] || loadingStates[configKey]) return;
    const routeName = settingsRoutes[configKey];
    loadingStates[configKey] = true;
    const previous = localConfig[configKey];
    localConfig[configKey] = !previous;
    const routeParams = routeName === 'settings.toggle-generic' ? { field: configKey } : {};
    router.patch(route(routeName, routeParams), {}, {
        onSuccess: () => { loadingStates[configKey] = false; },
        onError:   () => { localConfig[configKey] = previous; loadingStates[configKey] = false; },
        preserveState: true, preserveScroll: true,
    });
};

const notificationSettings = computed(() => {
    if (!configMeta.value || !config.value) return [];
    return Object.keys(configMeta.value)
        .filter(key => configMeta.value[key]?.category === 'notifications')
        .map(key => ({
            key,
            title:       configMeta.value[key]?.title || key,
            description: configMeta.value[key]?.description || '',
            enabled:     Boolean(config.value[key]),
            loading:     isSettingLoading(key),
        }));
});

const emailNotificationSettings = computed(() =>
    notificationSettings.value.filter(s => s.key.includes('email'))
);

const telegramNotificationSettings = computed(() =>
    notificationSettings.value.filter(s => !s.key.includes('email'))
);

const telegramSettings = computed(() => {
    if (!configMeta.value || !config.value) return [];
    return Object.keys(configMeta.value)
        .filter(key => configMeta.value[key]?.category === 'telegram')
        .map(key => ({
            key,
            title:       configMeta.value[key]?.title || key,
            description: configMeta.value[key]?.description || '',
            enabled:     Boolean(config.value[key]),
            loading:     isSettingLoading(key),
        }));
});

// ── General — URL timeout & thresholds ───────────────────────────────────────

const urlMonitorTimeoutSeconds = ref(Number(getConfig('url_monitor_timeout_seconds', 15)));
const isSavingUrlMonitorTimeout = ref(false);

const saveUrlMonitorTimeout = () => {
    if (isSavingUrlMonitorTimeout.value) return;
    const val = Number(urlMonitorTimeoutSeconds.value);
    if (!Number.isInteger(val) || val < 1 || val > 120) return;
    isSavingUrlMonitorTimeout.value = true;
    router.patch(route('settings.update-url-monitor-timeout'), { url_monitor_timeout_seconds: val }, {
        onSuccess: () => { localConfig.url_monitor_timeout_seconds = val; isSavingUrlMonitorTimeout.value = false; },
        onError:   () => { isSavingUrlMonitorTimeout.value = false; },
        preserveState: true, preserveScroll: true,
    });
};

// Only active channels can send, so only those are offered.
const activeTelegramChannels = computed(() => props.telegramConfigs.filter((channel) => channel.is_active));
const monitoringChannelId = ref(getConfig('monitoring_telegram_config_id', null));
const isSavingMonitoringChannel = ref(false);

const saveMonitoringChannel = () => {
    if (isSavingMonitoringChannel.value) return;
    isSavingMonitoringChannel.value = true;
    router.patch(route('settings.update-monitoring-telegram-channel'), { monitoring_telegram_config_id: monitoringChannelId.value }, {
        onSuccess: () => { localConfig.monitoring_telegram_config_id = monitoringChannelId.value; isSavingMonitoringChannel.value = false; },
        onError:   () => { isSavingMonitoringChannel.value = false; },
        preserveState: true, preserveScroll: true,
    });
};

// ── General — Ops Board clock ────────────────────────────────────────────────

const idleClockForm = useForm({
    ops_board_idle_minutes: getConfig('ops_board_idle_minutes', '') ?? '',
    ops_board_idle_url: getConfig('ops_board_idle_url', '') ?? '',
});

const saveIdleClock = () => {
    idleClockForm.patch(route('settings.update-ops-board-idle-clock'), { preserveScroll: true });
};

// ── General — Resolv connection ──────────────────────────────────────────────

const resolvForm = useForm({
    resolv_base_url: getConfig('resolv_base_url', '') ?? '',
    resolv_api_key: '',
    clear_resolv_api_key: false,
});

const saveResolvConnection = () => {
    resolvForm.patch(route('settings.update-resolv'), {
        preserveScroll: true,
        onSuccess: () => resolvForm.reset('resolv_api_key', 'clear_resolv_api_key'),
    });
};

const clearResolvKey = async () => {
    const ok = await confirm({
        title: 'Remove the Resolv key?',
        message: 'WatchTowerX will stop calling Resolv until a new key is saved.',
        confirmText: 'Remove key',
        type: 'danger',
    });
    if (!ok) return;
    resolvForm.clear_resolv_api_key = true;
    resolvForm.resolv_api_key = '';
    saveResolvConnection();
};

// ── General — GitHub connection ──────────────────────────────────────────────

const { formatDateTime } = useDateTime();

// A file input can't be cleared through v-model; a new key remounts it.
const githubKeyInput = ref(0);

const githubForm = useForm({
    _method: 'patch',
    github_organisation: getConfig('github_organisation', '') ?? '',
    github_app_id: getConfig('github_app_id', '') ?? '',
    github_installation_id: getConfig('github_installation_id', '') ?? '',
    github_private_key: null,
    clear_github_private_key: false,
});

// PHP only reads multipart bodies on POST, so the key upload is a POST spoofing PATCH.
const saveGitHubConnection = () => {
    githubForm.post(route('settings.update-github'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            githubForm.reset('github_private_key', 'clear_github_private_key');
            githubKeyInput.value++;
        },
    });
};

const clearGitHubKey = async () => {
    const ok = await confirm({
        title: 'Remove the GitHub private key?',
        message: 'WatchTowerX will stop reading GitHub until a new key is uploaded.',
        confirmText: 'Remove key',
        type: 'danger',
    });
    if (!ok) return;
    githubForm.clear_github_private_key = true;
    githubForm.github_private_key = null;
    saveGitHubConnection();
};

const githubTest = reactive({ running: false, ok: false, message: '' });

// The read-only permissions the plan asks the GitHub App for, by GitHub's names.
const GITHUB_PERMISSIONS = [
    { key: 'metadata', label: 'Metadata' },
    { key: 'actions', label: 'Actions' },
    { key: 'pull_requests', label: 'Pull requests' },
    { key: 'deployments', label: 'Deployments' },
    { key: 'contents', label: 'Contents' },
    { key: 'vulnerability_alerts', label: 'Dependabot alerts' },
    { key: 'security_events', label: 'Code scanning alerts' },
];

const testedPermissions = ref(null);
const githubPermissions = computed(() => testedPermissions.value ?? config.value?.github_permissions ?? null);

const testGitHubConnection = async () => {
    githubTest.running = true;
    githubTest.message = '';
    try {
        const { data } = await axios.post(route('settings.test-github'));
        const repos = `${data.repositories} ${data.repositories === 1 ? 'repository' : 'repositories'}`;
        const left = data.rate_limit ? ` · ${data.rate_limit.remaining.toLocaleString()} requests left this hour` : '';
        githubTest.ok = true;
        githubTest.message = `Connected · ${repos}${left}`;
        testedPermissions.value = data.permissions;
    } catch (error) {
        githubTest.ok = false;
        githubTest.message = error.response?.data?.message ?? 'GitHub could not be reached.';
    } finally {
        githubTest.running = false;
    }
};

const beaconSilenceThresholdMinutes = ref(Number(getConfig('beacon_silence_threshold_minutes', 5)));
const isSavingBeaconSilenceThreshold = ref(false);

const saveBeaconSilenceThreshold = () => {
    if (isSavingBeaconSilenceThreshold.value) return;
    const val = Number(beaconSilenceThresholdMinutes.value);
    if (!Number.isInteger(val) || val < 1 || val > 60) return;
    isSavingBeaconSilenceThreshold.value = true;
    router.patch(route('settings.update-beacon-silence-threshold'), { beacon_silence_threshold_minutes: val }, {
        onSuccess: () => { localConfig.beacon_silence_threshold_minutes = val; isSavingBeaconSilenceThreshold.value = false; },
        onError:   () => { isSavingBeaconSilenceThreshold.value = false; },
        preserveState: true, preserveScroll: true,
    });
};

const thresholds = ref([...(getConfig('resource_alert_thresholds', [50, 75, 90]))].sort((a, b) => a - b));
const newThreshold = ref(null);
const isSavingThresholds = ref(false);

const addThreshold = () => {
    const val = Number(newThreshold.value);
    if (!Number.isInteger(val) || val < 1 || val > 99) return;
    if (!thresholds.value.includes(val)) thresholds.value = [...thresholds.value, val].sort((a, b) => a - b);
    newThreshold.value = null;
};
const removeThreshold = (val) => { thresholds.value = thresholds.value.filter(t => t !== val); };
const saveThresholds = () => {
    if (isSavingThresholds.value || thresholds.value.length === 0) return;
    isSavingThresholds.value = true;
    router.patch(route('settings.update-resource-alert-thresholds'), { resource_alert_thresholds: thresholds.value }, {
        onSuccess: () => { isSavingThresholds.value = false; },
        onError:   () => { isSavingThresholds.value = false; },
        preserveState: true, preserveScroll: true,
    });
};

// ── Email — Alert Contacts ────────────────────────────────────────────────────

const contactFormMode  = ref(null); // null | 'create' | 'edit'
const editingContact   = ref(null);
const contactForm      = useForm({ name: '', email: '', is_active: true, monitored_system_ids: [] });

const openContactCreate = () => {
    contactForm.reset();
    contactForm.is_active            = true;
    contactForm.monitored_system_ids = [];
    editingContact.value  = null;
    contactFormMode.value = 'create';
};

const openContactEdit = (contact) => {
    contactForm.name                 = contact.name;
    contactForm.email                = contact.email;
    contactForm.is_active            = contact.is_active;
    contactForm.monitored_system_ids = (contact.monitored_systems ?? []).map(s => s.id);
    editingContact.value  = contact;
    contactFormMode.value = 'edit';
};

const closeContactForm = () => {
    contactFormMode.value = null;
    editingContact.value  = null;
    contactForm.reset();
};

const contactPanel = ref(null);
useDialogFocus(contactPanel, () => Boolean(contactFormMode.value), closeContactForm);

const submitContactForm = () => {
    if (contactFormMode.value === 'create') {
        contactForm.post(route('settings.contacts.store'), {
            preserveScroll: true,
            onSuccess: () => closeContactForm(),
        });
    } else {
        contactForm.patch(route('settings.contacts.update', editingContact.value.id), {
            preserveScroll: true,
            onSuccess: () => closeContactForm(),
        });
    }
};

const toggleContactActive = (contact) => {
    router.patch(route('settings.contacts.toggle-active', contact.id), {}, { preserveScroll: true });
};
const destroyContact = async (contact) => {
    const confirmed = await confirm({
        title: 'Delete Contact',
        message: `Delete ${contact.name} (${contact.email})? They will stop receiving alerts for every site. This cannot be undone.`,
        confirmText: 'Delete Contact',
    });
    if (!confirmed) return;
    router.delete(route('settings.contacts.destroy', contact.id), { preserveScroll: true });
};

// ── Email — Test Delivery ─────────────────────────────────────────────────────

const emailTestTabs = [
    { key: 'resource-threshold', label: 'Resource Threshold' },
    { key: 'site-down',          label: 'Site Down Alert'    },
    { key: 'site-up',            label: 'Site Up Alert'      },
    { key: 'welcome',            label: 'Welcome Email'      },
];
const activeEmailTestTab   = ref('resource-threshold');
const isSimpleEmailTestTab = computed(() => ['site-down', 'site-up', 'welcome'].includes(activeEmailTestTab.value));
const currentEmailTestTab  = computed(() => emailTestTabs.find(t => t.key === activeEmailTestTab.value));

const simpleForm = useForm({ to: '', type: '' });
const submitSimple = () => {
    simpleForm.type = activeEmailTestTab.value;
    simpleForm.post(route('settings.email-test.send'), { preserveScroll: true });
};

const metrics = [
    { key: 'cpu',  label: 'CPU'  },
    { key: 'ram',  label: 'RAM'  },
    { key: 'disk', label: 'Disk' },
];
const metricLabels = { cpu: 'CPU Usage', ram: 'RAM Usage', disk: 'Disk Usage' };

const serverState = reactive({});
props.systems.forEach(s => {
    serverState[s.id] = {
        enabled: false,
        metrics: {
            cpu:  { enabled: false, value: 85, threshold: 75 },
            ram:  { enabled: false, value: 80, threshold: 75 },
            disk: { enabled: false, value: 55, threshold: 50 },
        },
    };
});

const toggleSystem      = (id) => { serverState[id].enabled = !serverState[id].enabled; };
const activeMetricCount = (id) => Object.values(serverState[id]?.metrics ?? {}).filter(m => m.enabled).length;
const selectedCount     = computed(() => props.systems.filter(s => serverState[s.id]?.enabled).length);

const resourceTo      = ref('');
const resourceSending = ref(false);
const resourceErrors  = ref({});

const submitResource = () => {
    resourceErrors.value = {};
    if (!resourceTo.value) { resourceErrors.value.to = 'Recipient email is required.'; return; }
    const servers = props.systems
        .filter(s => serverState[s.id]?.enabled)
        .map(s => ({
            system_id: s.id,
            metrics:   Object.entries(serverState[s.id].metrics)
                .filter(([, m]) => m.enabled)
                .map(([key, m]) => ({ label: metricLabels[key], value: m.value, threshold: m.threshold })),
        }))
        .filter(s => s.metrics.length > 0);
    if (!servers.length) { resourceErrors.value.servers = 'Select at least one server with at least one metric enabled.'; return; }
    resourceSending.value = true;
    router.post(route('settings.email-test.send'), { type: 'resource-threshold', to: resourceTo.value, servers }, {
        onFinish: () => { resourceSending.value = false; },
        onError:  (e) => { resourceErrors.value = e; },
        preserveScroll: true,
    });
};

// ── Telegram — Bot Configurations ────────────────────────────────────────────

const localTelegramConfigs = ref(props.telegramConfigs.map(c => ({ ...c, _toggling: false })));

const toggleTelegramConfig = async (cfg) => {
    cfg._toggling = true;
    const newValue = !cfg.is_active;
    cfg.is_active = newValue;
    try {
        await axios.patch(route('api.settings.telegram-configs.toggle'), { name: cfg.name, is_active: newValue });
    } catch {
        cfg.is_active = !newValue;
    } finally {
        cfg._toggling = false;
    }
};

const deleteTelegramConfig = async (cfg) => {
    const confirmed = await confirm({
        title: 'Delete Telegram Channel',
        message: `Delete the Telegram channel "${cfg.name}"? This cannot be undone.`,
        confirmText: 'Delete Channel',
    });
    if (!confirmed) return;
    try {
        await axios.delete(route('api.settings.telegram-configs.delete'), { data: { name: cfg.name } });
        localTelegramConfigs.value = localTelegramConfigs.value.filter(c => c.name !== cfg.name);
        if (tgTestForm.config_name === cfg.name) tgTestForm.config_name = '';
    } catch {
        // silently fail — user can retry
    }
};

// ── Telegram — Slide-over form ────────────────────────────────────────────────

const telegramFormMode   = ref(null);
const editingConfig      = ref(null);
const telegramFormSaving = ref(false);
const telegramFormErrors = ref({});

const telegramForm = reactive({
    name:        '',
    bot_token:   '',
    chat_id:     '',
    description: '',
    is_active:   true,
});

const openCreateForm = () => {
    Object.assign(telegramForm, { name: '', bot_token: '', chat_id: '', description: '', is_active: true });
    telegramFormErrors.value = {};
    editingConfig.value      = null;
    telegramFormMode.value   = 'create';
};

const openEditForm = (cfg) => {
    Object.assign(telegramForm, { name: cfg.name, bot_token: '', chat_id: cfg.chat_id, description: cfg.description || '', is_active: cfg.is_active });
    telegramFormErrors.value = {};
    editingConfig.value      = cfg;
    telegramFormMode.value   = 'edit';
};

const closeTelegramForm = () => {
    telegramFormMode.value = null;
    editingConfig.value    = null;
};

const telegramPanel = ref(null);
useDialogFocus(telegramPanel, () => Boolean(telegramFormMode.value), closeTelegramForm);

const submitTelegramForm = async () => {
    telegramFormErrors.value = {};
    telegramFormSaving.value = true;
    try {
        if (telegramFormMode.value === 'create') {
            await axios.post(route('api.settings.telegram-configs.create'), {
                name:        telegramForm.name,
                bot_token:   telegramForm.bot_token,
                chat_id:     telegramForm.chat_id,
                description: telegramForm.description,
                is_active:   telegramForm.is_active,
            });
            localTelegramConfigs.value.push({
                name:             telegramForm.name,
                chat_id:          telegramForm.chat_id,
                description:      telegramForm.description,
                is_active:        telegramForm.is_active,
                bot_token_masked: '••••••••••••••••',
                _toggling:        false,
            });
        } else {
            const payload = {
                name:        editingConfig.value.name,
                chat_id:     telegramForm.chat_id,
                description: telegramForm.description,
                is_active:   telegramForm.is_active,
            };
            if (telegramForm.bot_token) payload.bot_token = telegramForm.bot_token;
            await axios.patch(route('api.settings.telegram-configs.update'), payload);
            const idx = localTelegramConfigs.value.findIndex(c => c.name === editingConfig.value.name);
            if (idx !== -1) {
                Object.assign(localTelegramConfigs.value[idx], {
                    chat_id:     telegramForm.chat_id,
                    description: telegramForm.description,
                    is_active:   telegramForm.is_active,
                });
            }
        }
        closeTelegramForm();
    } catch (err) {
        const errors = err.response?.data?.errors;
        const message = err.response?.data?.error || err.response?.data?.message;
        if (errors) {
            telegramFormErrors.value = Object.fromEntries(
                Object.entries(errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v])
            );
        } else if (message) {
            telegramFormErrors.value = { general: message };
        }
    } finally {
        telegramFormSaving.value = false;
    }
};

// ── Telegram — Test Notification ─────────────────────────────────────────────

const tgMessageTypes = [
    { key: 'site-down',          icon: '🚨', label: 'Site Down'      },
    { key: 'site-up',            icon: '✅', label: 'Site Up'        },
    { key: 'resource-threshold', icon: '⚠️', label: 'Resource Alert' },
    { key: 'custom',             icon: '✏️', label: 'Custom'         },
];

const tgTestForm = useForm({
    config_name:    '',
    message_type:   'site-down',
    custom_message: '',
});

const submitTelegramTest = () => {
    tgTestForm.post(route('settings.email-test.telegram'), { preserveScroll: true });
};

// ── Scheduled Tasks — List & filter ──────────────────────────────────────────

const taskSearch      = ref('');
const taskShowDeleted = ref(false);

const filteredTasks = computed(() => {
    let list = props.tasks;
    if (!taskShowDeleted.value) list = list.filter(t => !t.deleted_at);
    if (taskSearch.value) {
        const q = taskSearch.value.toLowerCase();
        list = list.filter(t =>
            t.task_name.toLowerCase().includes(q) ||
            t.command.toLowerCase().includes(q)
        );
    }
    return list;
});

const toggleTask = (task) => {
    router.patch(route('scheduled-tasks.toggle-enabled', task.id), {}, { preserveScroll: true });
};

const deleteTask = async (task) => {
    const confirmed = await confirm({
        title: 'Delete Scheduled Task',
        message: `Delete "${task.task_name}"? It stops running, and can be restored later.`,
        confirmText: 'Delete Task',
        type: 'warning',
    });
    if (!confirmed) return;
    router.delete(route('scheduled-tasks.destroy', task.id), { preserveScroll: true });
};

const restoreTask = (task) => {
    router.patch(route('scheduled-tasks.restore', task.id), {}, { preserveScroll: true });
};

const forceDeleteTask = async (task) => {
    const confirmed = await confirm({
        title: 'Permanently Delete Scheduled Task',
        message: `Permanently delete "${task.task_name}"? This cannot be undone.`,
        confirmText: 'Delete Permanently',
    });
    if (!confirmed) return;
    router.delete(route('scheduled-tasks.force-delete', task.id), { preserveScroll: true });
};

// ── Scheduled Tasks — Execute modal ──────────────────────────────────────────

const taskExecuting    = ref(null);
const showExecuteModal = ref(false);
const executeOutput    = ref('');
const executeSuccess   = ref(true);
const executeTaskTitle = ref('');
const executeForm      = useForm({});

const executeTask = (task) => {
    taskExecuting.value    = task.id;
    showExecuteModal.value = true;
    executeOutput.value    = '';
    executeTaskTitle.value = task.task_name;
    executeForm.post(route('scheduled-tasks.execute', task.id), {
        onSuccess: () => {
            executeOutput.value  = props.taskOutput || '(no output)';
            executeSuccess.value = props.taskSuccess !== false;
            taskExecuting.value  = null;
        },
        onError: () => {
            executeOutput.value  = 'An error occurred while executing the task.';
            executeSuccess.value = false;
            taskExecuting.value  = null;
        },
    });
};

const closeExecuteModal = () => {
    showExecuteModal.value = false;
    executeOutput.value    = '';
};

const executePanel = ref(null);
useDialogFocus(executePanel, () => showExecuteModal.value, closeExecuteModal);

// ── Scheduled Tasks — Slide-over form ────────────────────────────────────────

const cronExamples = [
    { expression: '*/5 * * * *', description: 'Every 5 min'       },
    { expression: '0 * * * *',   description: 'Every hour'         },
    { expression: '0 0 * * *',   description: 'Daily midnight'     },
    { expression: '0 9 * * 1-5', description: 'Weekdays 9 AM'      },
];

const taskFormMode   = ref(null);
const editingTask    = ref(null);
const taskFormSaving = ref(false);

const taskForm = useForm({
    task_name:       '',
    command:         '',
    cron_expression: '*/5 * * * *',
    is_enabled:      true,
    options: {
        withoutOverlapping: true,
        runInBackground:    false,
        appendOutputTo:     '',
    },
});

const openTaskCreate = () => {
    taskForm.reset();
    taskForm.cron_expression = '*/5 * * * *';
    taskForm.is_enabled      = true;
    taskForm.options         = { withoutOverlapping: true, runInBackground: false, appendOutputTo: '' };
    editingTask.value        = null;
    taskFormMode.value       = 'create';
};

const openTaskEdit = (task) => {
    taskForm.task_name       = task.task_name;
    taskForm.command         = task.command;
    taskForm.cron_expression = task.cron_expression;
    taskForm.is_enabled      = task.is_enabled;
    taskForm.options         = { ...(task.options || { withoutOverlapping: true, runInBackground: false, appendOutputTo: '' }) };
    editingTask.value        = task;
    taskFormMode.value       = 'edit';
};

const closeTaskForm = () => {
    taskFormMode.value = null;
    editingTask.value  = null;
    taskForm.reset();
};

const taskPanel = ref(null);
useDialogFocus(taskPanel, () => Boolean(taskFormMode.value), closeTaskForm);

const submitTaskForm = () => {
    if (taskFormMode.value === 'create') {
        taskForm.post(route('scheduled-tasks.store'), {
            onSuccess: () => closeTaskForm(),
        });
    } else {
        taskForm.put(route('scheduled-tasks.update', editingTask.value.id), {
            onSuccess: () => closeTaskForm(),
        });
    }
};
</script>

<style scoped>
/* ── Layout ─────────────────────────────────────────────────────────────── */
.settings-card {
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
    border-radius: 8px;
    padding: 1.25rem;
}
.settings-card-title {
    font-size: 1rem;
    font-weight: 600;
    color: var(--text-primary);
    margin-bottom: 0.375rem;
}
.settings-card-desc {
    font-size: 0.875rem;
    color: var(--text-secondary);
    margin-bottom: 1.25rem;
}

/* ── Action link ─────────────────────────────────────────────────────────── */
.action-link {
    display: inline-flex; align-items: center; gap: 0.375rem;
    font-size: 0.875rem; font-weight: 500;
    color: var(--text-accent); opacity: 0.85;
    transition: opacity 150ms; flex-shrink: 0;
}
.action-link:hover { opacity: 1; }

/* ── Buttons ─────────────────────────────────────────────────────────────── */
.save-btn {
    border: 1px solid color-mix(in srgb, var(--text-accent) 35%, transparent);
    background: color-mix(in srgb, var(--text-accent) 12%, transparent);
    color: var(--text-accent);
    border-radius: 8px; padding: 0.5rem 0.75rem;
    font-size: 0.875rem; font-weight: 600;
    transition: all 150ms; cursor: pointer;
}
.save-btn:hover:not(:disabled) { background: color-mix(in srgb, var(--text-accent) 18%, transparent); border-color: color-mix(in srgb, var(--text-accent) 45%, transparent); }
.save-btn:disabled { opacity: 0.55; cursor: not-allowed; }

.secondary-btn {
    display: inline-flex; align-items: center; gap: 0.375rem;
    border: 1px solid var(--btn-default-border);
    background: var(--surface-subtle);
    color: var(--text-secondary);
    border-radius: 8px; padding: 0.5rem 0.75rem;
    font-size: 0.875rem; font-weight: 500;
    transition: all 150ms; cursor: pointer; flex-shrink: 0;
}
.secondary-btn:hover { background: var(--surface-strong); color: var(--text-primary); }

.cancel-btn {
    border: 1px solid var(--border-primary);
    background: transparent; color: var(--text-secondary);
    border-radius: 8px; padding: 0.5rem 0.75rem;
    font-size: 0.875rem; transition: all 150ms; cursor: pointer;
}
.cancel-btn:hover { color: var(--text-primary); }

/* ── Inputs ──────────────────────────────────────────────────────────────── */
.form-input {
    background: var(--surface-subtle);
    border: 1px solid var(--btn-default-border);
    border-radius: 8px; padding: 0.5rem 0.625rem;
    color: var(--text-primary); font-size: 0.875rem;
}
.form-input::placeholder { color: var(--text-secondary); opacity: 0.6; }
.form-input:focus { outline: none; border-color: color-mix(in srgb, var(--text-accent) 50%, transparent); box-shadow: 0 0 0 2px color-mix(in srgb, var(--text-accent) 15%, transparent); }

.timeout-input {
    width: 88px;
    background: var(--surface-subtle);
    border: 1px solid var(--btn-default-border);
    border-radius: 8px; padding: 0.5rem 0.625rem;
    color: var(--text-primary); font-size: 0.875rem;
}
.channel-select { width: auto; min-width: 14rem; }
.resolv-input { width: 100%; max-width: 28rem; }

.github-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
    gap: 0.75rem;
}

.github-file {
    display: block;
    max-width: 28rem;
    color: var(--text-secondary);
    font-size: 0.8125rem;
}

.github-test--ok { color: var(--status-success); }

.github-permissions {
    display: grid;
    gap: 0.5rem;
    padding: 0.75rem 0.875rem;
    border: 1px solid var(--border-secondary);
    border-radius: 10px;
}

.github-permissions__list {
    display: flex;
    flex-wrap: wrap;
    gap: 0.375rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.github-chip {
    padding: 0.25rem 0.625rem;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 500;
}

.github-chip--granted {
    color: var(--status-success);
    background: color-mix(in srgb, var(--status-success) 15%, transparent);
}

.github-chip--missing {
    color: var(--status-warning);
    background: color-mix(in srgb, var(--status-warning) 15%, transparent);
}
.github-test--error { color: var(--status-error); }
.timeout-input:focus { outline: none; border-color: color-mix(in srgb, var(--text-accent) 50%, transparent); box-shadow: 0 0 0 2px color-mix(in srgb, var(--text-accent) 15%, transparent); }

/* ── Theme buttons ───────────────────────────────────────────────────────── */
.theme-btn {
    display: inline-flex; align-items: center; justify-content: center;
    padding: 0.5rem; border-radius: 6px;
    border: 1px solid var(--border-primary);
    background: var(--bg-hover); color: var(--text-secondary);
    transition: all 150ms; cursor: pointer;
}
.theme-btn:hover:not(:disabled) { background: color-mix(in srgb, var(--text-accent) 10%, transparent); border-color: color-mix(in srgb, var(--text-accent) 20%, transparent); color: var(--text-accent); }
.theme-btn-active { background: color-mix(in srgb, var(--text-accent) 15%, transparent) !important; border-color: color-mix(in srgb, var(--text-accent) 30%, transparent) !important; color: var(--text-accent) !important; }
.theme-btn-disabled, .theme-btn:disabled { opacity: 0.5; cursor: not-allowed; }

/* ── Threshold tags ──────────────────────────────────────────────────────── */
.threshold-tag {
    display: inline-flex; align-items: center; gap: 0.25rem;
    padding: 0.25rem 0.625rem; border-radius: 9999px;
    border: 1px solid color-mix(in srgb, var(--text-accent) 30%, transparent);
    background: color-mix(in srgb, var(--text-accent) 10%, transparent);
    color: var(--text-accent); font-size: 0.8125rem; font-weight: 500;
}
.threshold-tag-remove {
    display: inline-flex; align-items: center; justify-content: center;
    width: 1rem; height: 1rem; border-radius: 9999px;
    background: transparent; color: var(--text-accent);
    font-size: 1rem; line-height: 1; opacity: 0.6; cursor: pointer; transition: opacity 150ms;
}
.threshold-tag-remove:hover:not(:disabled) { opacity: 1; }
.threshold-tag-remove:disabled { cursor: not-allowed; }

/* ── Section divider ─────────────────────────────────────────────────────── */
.section-divider {
    display: flex; align-items: center; gap: 0.75rem;
}
.section-divider::before,
.section-divider::after {
    content: ''; flex: 1;
    border-top: 1px solid var(--border-primary);
}
.section-divider-label {
    font-size: 0.6875rem; font-weight: 600; letter-spacing: 0.08em;
    text-transform: uppercase; color: var(--text-secondary);
    opacity: 0.6; white-space: nowrap;
}
</style>
