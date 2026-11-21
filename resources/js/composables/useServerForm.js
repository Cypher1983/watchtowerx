import { useForm } from '@inertiajs/vue3';

const FIELDS = [
    'name', 'hostname', 'env_type', 'notes',
    'isp_id', 'location', 'plan_reference', 'monthly_cost',
    'cpu_cores', 'ram_gb', 'disk_gb', 'os', 'os_version',
    'web_server', 'php_version', 'database', 'tech_notes',
    'owner', 'owner_contact', 'purchased_at', 'renewal_at', 'end_of_life_at',
];

const DATE_FIELDS = ['purchased_at', 'renewal_at', 'end_of_life_at'];

/**
 * Server create/edit form state. IP addresses are edited as one comma separated
 * text field and sent as an array.
 */
export function useServerForm(server = null) {
    const initial = { is_active: server?.is_active ?? true };

    for (const field of FIELDS) {
        let value = server?.[field] ?? '';
        // Dates arrive as ISO timestamps; <input type="date"> wants YYYY-MM-DD.
        if (DATE_FIELDS.includes(field) && value) value = String(value).slice(0, 10);
        initial[field] = value;
    }
    initial.ip_text = (server?.ip_addresses ?? []).join(', ');

    const form = useForm(initial);

    form.transform(({ ip_text, ...data }) => ({
        ...data,
        ip_addresses: ip_text.split(/[\s,]+/).map((ip) => ip.trim()).filter(Boolean),
    }));

    return form;
}
