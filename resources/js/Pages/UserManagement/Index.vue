<template>
    <AuthenticatedLayout>
        <Head title="User Management" />

        <header class="dashboard-header">
            <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="dashboard-title">User Management</h1>
                        <p class="dashboard-subtitle">Manage user roles and permissions</p>
                    </div>
                </div>
            </div>
        </header>

        <div class="dashboard-content">
            <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                <!-- Users Table -->
                <div class="users-container">
                    <div class="users-card">
                        <div class="users-header">
                            <h3 class="users-title">System Users</h3>
                            <p class="users-description">
                                Manage user roles and access permissions
                            </p>
                        </div>

                        <div class="users-table-container">
                            <table class="users-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th>Joined</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="user in users" :key="user.id" class="user-row">
                                        <td>
                                            <div class="user-name">{{ user.name }}</div>
                                        </td>
                                        <td>
                                            <div class="user-email">{{ user.email }}</div>
                                        </td>
                                        <td>
                                            <div class="role-badges">
                                                <span 
                                                    v-for="role in user.roles" 
                                                    :key="role"
                                                    :class="getRoleBadgeClass(role)"
                                                    class="role-badge"
                                                >
                                                    {{ role }}
                                                </span>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="user-date">{{ user.created_at }}</div>
                                        </td>
                                        <td>
                                            <div class="user-actions">
                                                <select 
                                                    :value="user.roles[0] || ''"
                                                    @change="updateUserRole(user, $event.target.value)"
                                                    class="role-select"
                                                    :disabled="user.id === $page.props.auth.user.id"
                                                >
                                                    <option value="">No role</option>
                                                    <option 
                                                        v-for="role in roles" 
                                                        :key="role.id"
                                                        :value="role.name"
                                                    >
                                                        {{ role.name }}
                                                    </option>
                                                </select>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';

const props = defineProps({
    users: Array,
    roles: Array,
});

const getRoleBadgeClass = (role) => {
    const classes = {
        'admin': 'role-badge-admin',
        'manager': 'role-badge-manager', 
        'viewer': 'role-badge-viewer',
    };
    return classes[role] || 'role-badge-default';
};

const updateUserRole = (user, newRole) => {
    if (user.id === $page.props.auth.user.id) {
        alert('You cannot change your own role');
        return;
    }

    router.patch(route('users.update-roles', user.id), {
        roles: newRole ? [newRole] : []
    }, {
        preserveScroll: true,
        onSuccess: () => {
            // Update local data
            const userIndex = props.users.findIndex(u => u.id === user.id);
            if (userIndex !== -1) {
                props.users[userIndex].roles = newRole ? [newRole] : [];
            }
        }
    });
};
</script>

<style scoped>
.users-container {
    max-width: 1280px;
    margin: 0 auto;
}

.users-card {
    background: #0b1220;
    border-radius: 12px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    overflow: hidden;
}

.users-header {
    padding: 24px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.users-title {
    font-size: 1.25rem;
    font-weight: 600;
    color: #e6eef6;
    margin: 0 0 4px 0;
}

.users-description {
    font-size: 0.875rem;
    color: #9aa4b2;
    margin: 0;
}

.users-table-container {
    overflow-x: auto;
}

.users-table {
    width: 100%;
    border-collapse: collapse;
}

.users-table th {
    padding: 16px 24px;
    text-align: left;
    font-weight: 600;
    font-size: 0.875rem;
    color: #9aa4b2;
    background: rgba(255, 255, 255, 0.02);
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.user-row {
    border-bottom: 1px solid rgba(255, 255, 255, 0.05);
    transition: background-color 0.2s ease;
}

.user-row:hover {
    background: rgba(255, 255, 255, 0.02);
}

.users-table td {
    padding: 16px 24px;
    vertical-align: middle;
}

.user-name {
    font-weight: 500;
    color: #e6eef6;
}

.user-email {
    color: #9aa4b2;
    font-size: 0.875rem;
}

.user-date {
    color: #9aa4b2;
    font-size: 0.875rem;
}

.role-badges {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.role-badge {
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.75rem;
    font-weight: 500;
    text-transform: capitalize;
}

.role-badge-admin {
    background: rgba(239, 68, 68, 0.1);
    color: #f87171;
    border: 1px solid rgba(239, 68, 68, 0.2);
}

.role-badge-manager {
    background: rgba(59, 130, 246, 0.1);
    color: #60a5fa;
    border: 1px solid rgba(59, 130, 246, 0.2);
}

.role-badge-viewer {
    background: rgba(34, 197, 94, 0.1);
    color: #4ade80;
    border: 1px solid rgba(34, 197, 94, 0.2);
}

.role-badge-default {
    background: rgba(156, 163, 175, 0.1);
    color: #9ca3af;
    border: 1px solid rgba(156, 163, 175, 0.2);
}

.role-select {
    background: #1a2332;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 6px;
    padding: 6px 10px;
    color: #e6eef6;
    font-size: 0.875rem;
    cursor: pointer;
    transition: border-color 0.2s ease;
}

.role-select:hover {
    border-color: rgba(255, 255, 255, 0.2);
}

.role-select:focus {
    outline: none;
    border-color: #60a5fa;
    box-shadow: 0 0 0 1px #60a5fa;
}

.role-select:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.user-actions {
    display: flex;
    gap: 8px;
    align-items: center;
}

/* Responsive design */
@media (max-width: 768px) {
    .users-table-container {
        font-size: 0.875rem;
    }
    
    .users-table th,
    .users-table td {
        padding: 12px 16px;
    }
    
    .users-header {
        padding: 20px;
    }
}
</style>