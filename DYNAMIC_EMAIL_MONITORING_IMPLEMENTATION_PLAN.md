# Dynamic Email Monitoring System Implementation Plan

## Overview

This implementation plan transforms the current hardcoded email monitoring system into a dynamic, database-driven solution that can be fully managed from the frontend. The plan combines two key improvements:

1. **Database-Driven Handler Management**: Store email handlers in the database with configurable parameters
2. **Dynamic Data Extraction**: Configurable field extraction rules instead of hardcoded logic

## Current System Analysis

### Existing Components

-   **Commands**: `MonitorRASupportEmail`, `MonitorSanralEmail`
-   **Handlers**: 6 hardcoded handler classes in `app/Services/EmailHandlers/`
-   **Data Extraction**: Mix of regex patterns and DOM parsing
-   **Configuration**: Hardcoded in handler classes
-   **Management**: No frontend interface

### Pain Points

-   Cannot add/modify handlers without code deployment
-   Hardcoded extraction logic limits flexibility
-   No validation or error handling for extraction failures
-   Difficult to test different email formats
-   No user-friendly configuration interface

## Implementation Architecture

### Core Components

```
Database Layer
├── email_handlers (main handler config)
├── email_handler_fields (field definitions)
├── email_handler_templates (message templates)
└── email_processing_logs (detailed logs)

Service Layer
├── EmailHandlerService (loads and executes handlers)
├── DataExtractionService (handles field extraction)
├── EmailValidationService (validates extracted data)
└── TemplateService (renders messages)

Frontend Layer
├── EmailHandlers/Index.vue (handler management)
├── EmailHandlers/CreateEdit.vue (handler configuration)
├── EmailHandlers/FieldBuilder.vue (field configuration UI)
└── EmailHandlers/TemplateEditor.vue (message template editor)
```

## Step-by-Step Implementation Plan

### Phase 1: Database Schema & Models

#### Step 1.1: Create Email Handler Tables

```sql
-- Migration: create_email_handlers_table.php
Schema::create('email_handlers', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('handler_class')->nullable(); // For custom handlers
    $table->boolean('is_enabled')->default(true);
    $table->integer('priority')->default(0);
    $table->json('detection_conditions'); // from_emails, subject_patterns
    $table->json('extraction_config'); // field extraction rules
    $table->json('message_config'); // template and telegram settings
    $table->json('processing_rules'); // mark_as_read, stop_on_match, etc.
    $table->timestamps();
});

-- Migration: create_email_handler_fields_table.php
Schema::create('email_handler_fields', function (Blueprint $table) {
    $table->id();
    $table->foreignId('email_handler_id')->constrained()->onDelete('cascade');
    $table->string('field_key'); // task_id, summary, etc.
    $table->string('label');
    $table->string('extraction_method'); // regex, dom, text_pattern
    $table->json('extraction_config'); // method-specific config
    $table->json('transformations')->nullable(); // post-processing
    $table->json('validation_rules')->nullable();
    $table->string('fallback_value')->default('N/A');
    $table->boolean('required')->default(false);
    $table->integer('sort_order')->default(0);
    $table->timestamps();
});

-- Migration: create_email_handler_templates_table.php
Schema::create('email_handler_templates', function (Blueprint $table) {
    $table->id();
    $table->foreignId('email_handler_id')->constrained()->onDelete('cascade');
    $table->string('template_type'); // telegram, email, etc.
    $table->text('template_content');
    $table->json('template_variables'); // available placeholders
    $table->timestamps();
});
```

#### Step 1.2: Create Eloquent Models

```php
// app/Models/EmailHandler.php
class EmailHandler extends Model
{
    protected $fillable = [
        'name', 'handler_class', 'is_enabled', 'priority',
        'detection_conditions', 'extraction_config',
        'message_config', 'processing_rules'
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'detection_conditions' => 'array',
        'extraction_config' => 'array',
        'message_config' => 'array',
        'processing_rules' => 'array',
    ];

    public function fields()
    {
        return $this->hasMany(EmailHandlerField::class)->orderBy('sort_order');
    }

    public function templates()
    {
        return $this->hasMany(EmailHandlerTemplate::class);
    }
}

// app/Models/EmailHandlerField.php
class EmailHandlerField extends Model
{
    protected $fillable = [
        'field_key', 'label', 'extraction_method',
        'extraction_config', 'transformations',
        'validation_rules', 'fallback_value',
        'required', 'sort_order'
    ];

    protected $casts = [
        'extraction_config' => 'array',
        'transformations' => 'array',
        'validation_rules' => 'array',
        'required' => 'boolean',
    ];

    public function handler()
    {
        return $this->belongsTo(EmailHandler::class);
    }
}
```

### Phase 2: Core Services

#### Step 2.1: Data Extraction Service

```php
// app/Services/Email/DataExtractionService.php
class DataExtractionService
{
    public function extractFields(array $fields, $message, $body): array
    {
        $extractedData = [];

        foreach ($fields as $field) {
            $value = $this->extractField($field, $message, $body);
            $value = $this->applyTransformations($value, $field['transformations'] ?? []);
            $value = $this->validateField($value, $field['validation_rules'] ?? []);

            $extractedData[$field['field_key']] = $value ?: $field['fallback_value'];
        }

        return $extractedData;
    }

    private function extractField(array $field, $message, $body): ?string
    {
        return match ($field['extraction_method']) {
            'regex' => $this->extractByRegex($body, $field['extraction_config']),
            'dom' => $this->extractByDom($body, $field['extraction_config']),
            'header' => $this->extractFromHeader($message, $field['extraction_config']),
            'text_pattern' => $this->extractByTextPattern($body, $field['extraction_config']),
            default => null,
        };
    }

    private function extractByRegex(string $content, array $config): ?string
    {
        if (!preg_match($config['pattern'], $content, $matches)) {
            return null;
        }

        $group = $config['group'] ?? 1;
        return $matches[$group] ?? null;
    }

    private function extractByDom(string $content, array $config): ?string
    {
        if (!str_contains($content, '<')) {
            return null; // Not HTML
        }

        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8">' . $content);
        $xpath = new DOMXPath($doc);

        $nodes = $xpath->query($config['selector']);
        if ($nodes->length === 0) {
            return null;
        }

        $node = $nodes->item(0);
        $value = $config['attribute'] === 'html'
            ? $doc->saveHTML($node)
            : $node->nodeValue;

        return $this->cleanHtml($value);
    }

    private function applyTransformations(?string $value, array $transformations): ?string
    {
        if (!$value) return $value;

        foreach ($transformations as $transformation) {
            $value = match ($transformation['type']) {
                'clean_html' => $this->cleanHtml($value),
                'truncate' => $this->truncate($value, $transformation['options']['max_length'] ?? 1000),
                'regex_replace' => preg_replace(
                    $transformation['pattern'],
                    $transformation['replacement'],
                    $value
                ),
                'trim' => trim($value),
                default => $value,
            };
        }

        return $value;
    }

    private function cleanHtml(string $html): string
    {
        return trim(preg_replace('/\s+/', ' ', strip_tags($html)));
    }
}
```

#### Step 2.2: Email Handler Service

```php
// app/Services/Email/EmailHandlerService.php
class EmailHandlerService
{
    public function __construct(
        private DataExtractionService $extractionService,
        private TemplateService $templateService,
        private TelegramService $telegramService
    ) {}

    public function processMessage($message, $body): bool
    {
        $handlers = EmailHandler::where('is_enabled', true)
            ->orderBy('priority')
            ->get();

        foreach ($handlers as $handler) {
            if ($this->matchesConditions($message, $handler)) {
                return $this->executeHandler($handler, $message, $body);
            }
        }

        return false;
    }

    private function matchesConditions($message, EmailHandler $handler): bool
    {
        $conditions = $handler->detection_conditions;

        // Check from emails
        if (isset($conditions['from_emails'])) {
            $fromEmail = $message->getFrom()[0]->mailbox . '@' . $message->getFrom()[0]->host;
            if (!in_array($fromEmail, $conditions['from_emails'])) {
                return false;
            }
        }

        // Check subject patterns
        if (isset($conditions['subject_patterns'])) {
            $subject = $message->getSubject();
            $matchesAny = false;
            foreach ($conditions['subject_patterns'] as $pattern) {
                if (str_contains($subject, $pattern)) {
                    $matchesAny = true;
                    break;
                }
            }
            if (!$matchesAny) return false;
        }

        return true;
    }

    private function executeHandler(EmailHandler $handler, $message, $body): bool
    {
        // Extract data
        $fields = $handler->fields->toArray();
        $extractedData = $this->extractionService->extractFields($fields, $message, $body);

        // Add default fields
        $extractedData['subject'] = $message->getSubject();
        $extractedData['from_email'] = $message->getFrom()[0]->mailbox . '@' . $message->getFrom()[0]->host;
        $extractedData['from_name'] = $message->getFrom()[0]->personal ?? $extractedData['from_email'];

        // Render message
        $template = $handler->templates()->where('template_type', 'telegram')->first();
        if (!$template) return false;

        $messageText = $this->templateService->render(
            $template->template_content,
            $extractedData
        );

        // Send to Telegram
        $config = $handler->message_config;
        $this->telegramService->sendMessage(
            config($config['bot_token_config']),
            config($config['chat_id_config']),
            $messageText
        );

        // Mark as read if configured
        if ($handler->processing_rules['mark_as_read'] ?? false) {
            $message->setFlag('Seen');
        }

        return true;
    }
}
```

#### Step 2.3: Template Service

```php
// app/Services/Email/TemplateService.php
class TemplateService
{
    public function render(string $template, array $data): string
    {
        // Replace placeholders like {field_key}
        $rendered = preg_replace_callback('/\{([^}]+)\}/', function ($matches) use ($data) {
            $key = $matches[1];
            return $data[$key] ?? '';
        }, $template);

        return $rendered;
    }
}
```

### Phase 3: Update Commands

#### Step 3.1: Refactor MonitorRASupportEmail Command

```php
// app/Console/Commands/MonitorRASupportEmail.php
class MonitorRASupportEmail extends Command
{
    public function __construct(
        private EmailHandlerService $handlerService,
        private EmailProcessedService $emailProcessedService
    ) {
        parent::__construct();
    }

    public function handle()
    {
        $client = Client::account('rasupport');
        $client->connect();
        $folder = $client->getFolder('INBOX');
        $messages = $folder->query()->unseen()->get();

        $handledCount = 0;
        foreach ($messages as $message) {
            $body = $message->getHTMLBody() ?: $message->getTextBody();

            if ($this->handlerService->processMessage($message, $body)) {
                $handledCount++;
            }
        }

        if (count($messages) > 0) {
            $this->emailProcessedService->recordEmailProcessed($handledCount);
        }

        $this->info("Processed {$handledCount} new messages. " . count($messages) . " total messages checked.");
        return $handledCount > 0;
    }
}
```

### Phase 4: Frontend Implementation

#### Step 4.1: Email Handlers Index Page

```vue
<!-- resources/js/Pages/EmailHandlers/Index.vue -->
<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex justify-between items-center">
                <h2 class="text-xl font-semibold text-light">Email Handlers</h2>
                <Link
                    :href="route('email-handlers.create')"
                    class="btn-primary"
                >
                    Add Handler
                </Link>
            </div>
        </template>

        <div class="bg-dark-card rounded-lg border border-white/10">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-white/5 border-b border-white/10">
                        <tr>
                            <th
                                class="px-6 py-4 text-left text-xs font-medium text-muted uppercase"
                            >
                                Name
                            </th>
                            <th
                                class="px-6 py-4 text-left text-xs font-medium text-muted uppercase"
                            >
                                Priority
                            </th>
                            <th
                                class="px-6 py-4 text-left text-xs font-medium text-muted uppercase"
                            >
                                Status
                            </th>
                            <th
                                class="px-6 py-4 text-left text-xs font-medium text-muted uppercase"
                            >
                                Fields
                            </th>
                            <th
                                class="px-6 py-4 text-left text-xs font-medium text-muted uppercase"
                            >
                                Actions
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                        <tr v-for="handler in handlers" :key="handler.id">
                            <td class="px-6 py-4">{{ handler.name }}</td>
                            <td class="px-6 py-4">{{ handler.priority }}</td>
                            <td class="px-6 py-4">
                                <span
                                    :class="
                                        handler.is_enabled
                                            ? 'text-green-400'
                                            : 'text-red-400'
                                    "
                                >
                                    {{
                                        handler.is_enabled
                                            ? "Enabled"
                                            : "Disabled"
                                    }}
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                {{ handler.fields_count }}
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex space-x-2">
                                    <Link
                                        :href="
                                            route(
                                                'email-handlers.edit',
                                                handler.id
                                            )
                                        "
                                        class="text-blue-400 hover:text-blue-300"
                                    >
                                        Edit
                                    </Link>
                                    <button
                                        @click="toggleEnabled(handler)"
                                        class="text-yellow-400 hover:text-yellow-300"
                                    >
                                        {{
                                            handler.is_enabled
                                                ? "Disable"
                                                : "Enable"
                                        }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { ref } from "vue";
import { router } from "@inertiajs/vue3";

const props = defineProps({
    handlers: Array,
});

const toggleEnabled = (handler) => {
    router.patch(route("email-handlers.toggle-enabled", handler.id));
};
</script>
```

#### Step 4.2: Handler Creation/Edit Form

```vue
<!-- resources/js/Pages/EmailHandlers/CreateEdit.vue -->
<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex justify-between items-center">
                <h2 class="text-xl font-semibold text-light">
                    {{ handler.id ? "Edit" : "Create" }} Email Handler
                </h2>
            </div>
        </template>

        <form @submit.prevent="submit" class="space-y-6">
            <!-- Basic Information -->
            <div class="bg-dark-card rounded-lg p-6 border border-white/10">
                <h3 class="text-lg font-medium text-light mb-4">
                    Basic Information
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="form-label">Handler Name</label>
                        <TextInput v-model="form.name" class="form-input" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div>
                        <label class="form-label">Priority</label>
                        <TextInput
                            v-model="form.priority"
                            type="number"
                            class="form-input"
                        />
                        <InputError :message="form.errors.priority" />
                    </div>
                </div>
            </div>

            <!-- Detection Conditions -->
            <div class="bg-dark-card rounded-lg p-6 border border-white/10">
                <h3 class="text-lg font-medium text-light mb-4">
                    Detection Conditions
                </h3>

                <div class="space-y-4">
                    <div>
                        <label class="form-label">From Email Addresses</label>
                        <textarea
                            v-model="form.detection_conditions.from_emails_text"
                            class="form-input"
                            placeholder="jaco.ferreira@sasol.com&#10;zenzele@sasol.com"
                            rows="3"
                        ></textarea>
                        <p class="text-sm text-muted mt-1">
                            One email per line
                        </p>
                    </div>

                    <div>
                        <label class="form-label">Subject Patterns</label>
                        <textarea
                            v-model="
                                form.detection_conditions.subject_patterns_text
                            "
                            class="form-input"
                            placeholder="Action Required&#10;New Ticket"
                            rows="3"
                        ></textarea>
                        <p class="text-sm text-muted mt-1">
                            One pattern per line (partial matches)
                        </p>
                    </div>
                </div>
            </div>

            <!-- Field Configuration -->
            <FieldBuilder v-model="fields" />

            <!-- Message Template -->
            <div class="bg-dark-card rounded-lg p-6 border border-white/10">
                <h3 class="text-lg font-medium text-light mb-4">
                    Message Template
                </h3>

                <div class="space-y-4">
                    <div>
                        <label class="form-label"
                            >Telegram Message Template</label
                        >
                        <textarea
                            v-model="form.template_content"
                            class="form-input font-mono"
                            rows="8"
                            placeholder="*{{subject}}*&#10;&#10;*Task ID:* {{task_id}}&#10;*Summary:* {{summary}}"
                        ></textarea>
                        <p class="text-sm text-muted mt-1">
                            Use {{ field_key }} for dynamic content. Available:
                            {{ availableFields.join(", ") }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Telegram Configuration -->
            <div class="bg-dark-card rounded-lg p-6 border border-white/10">
                <h3 class="text-lg font-medium text-light mb-4">
                    Telegram Configuration
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="form-label">Bot Token Config</label>
                        <select
                            v-model="form.message_config.bot_token_config"
                            class="form-input"
                        >
                            <option value="app.telegram_sasol_bot_token">
                                Sasol Bot
                            </option>
                            <option value="app.telegram_support_bot_token">
                                Support Bot
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="form-label">Chat ID Config</label>
                        <select
                            v-model="form.message_config.chat_id_config"
                            class="form-input"
                        >
                            <option value="app.telegram_sasol_chat_id">
                                Sasol Chat
                            </option>
                            <option value="app.telegram_support_chat_id">
                                Support Chat
                            </option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="flex justify-end space-x-4">
                <Link
                    :href="route('email-handlers.index')"
                    class="btn-secondary"
                >
                    Cancel
                </Link>
                <PrimaryButton :disabled="form.processing">
                    {{ handler.id ? "Update" : "Create" }} Handler
                </PrimaryButton>
            </div>
        </form>
    </AuthenticatedLayout>
</template>
```

#### Step 4.3: Field Builder Component

```vue
<!-- resources/js/Components/EmailHandlers/FieldBuilder.vue -->
<template>
    <div class="bg-dark-card rounded-lg p-6 border border-white/10">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-medium text-light">Field Configuration</h3>
            <button @click="addField" class="btn-secondary text-sm">
                Add Field
            </button>
        </div>

        <div class="space-y-4">
            <div
                v-for="(field, index) in fields"
                :key="index"
                class="border border-white/10 rounded-lg p-4"
            >
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                    <div>
                        <label class="form-label">Field Key</label>
                        <TextInput
                            v-model="field.field_key"
                            class="form-input"
                        />
                    </div>

                    <div>
                        <label class="form-label">Label</label>
                        <TextInput v-model="field.label" class="form-input" />
                    </div>

                    <div>
                        <label class="form-label">Extraction Method</label>
                        <select
                            v-model="field.extraction_method"
                            class="form-input"
                        >
                            <option value="regex">Regex Pattern</option>
                            <option value="dom">DOM Selector</option>
                            <option value="text_pattern">Text Pattern</option>
                            <option value="header">Email Header</option>
                        </select>
                    </div>
                </div>

                <!-- Method-specific configuration -->
                <div
                    v-if="field.extraction_method === 'regex'"
                    class="space-y-2"
                >
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="form-label">Regex Pattern</label>
                            <TextInput
                                v-model="field.extraction_config.pattern"
                                class="form-input font-mono"
                                placeholder="/Task ID:\\s*(\\d+)/i"
                            />
                        </div>
                        <div>
                            <label class="form-label">Capture Group</label>
                            <TextInput
                                v-model="field.extraction_config.group"
                                type="number"
                                class="form-input"
                                placeholder="1"
                            />
                        </div>
                    </div>
                </div>

                <div
                    v-else-if="field.extraction_method === 'dom'"
                    class="space-y-2"
                >
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="form-label">XPath Selector</label>
                            <TextInput
                                v-model="field.extraction_config.selector"
                                class="form-input font-mono"
                                placeholder="//td[contains(text(), 'Summary')]/following-sibling::td[1]"
                            />
                        </div>
                        <div>
                            <label class="form-label">Attribute</label>
                            <select
                                v-model="field.extraction_config.attribute"
                                class="form-input"
                            >
                                <option value="textContent">
                                    Text Content
                                </option>
                                <option value="html">HTML Content</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="flex justify-between items-center mt-4">
                    <div class="flex items-center space-x-4">
                        <label class="flex items-center">
                            <input
                                type="checkbox"
                                v-model="field.required"
                                class="mr-2"
                            />
                            Required
                        </label>
                        <div class="w-32">
                            <label class="form-label">Fallback</label>
                            <TextInput
                                v-model="field.fallback_value"
                                class="form-input"
                            />
                        </div>
                    </div>

                    <button
                        @click="removeField(index)"
                        class="text-red-400 hover:text-red-300"
                    >
                        Remove
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref } from "vue";

const props = defineProps({
    modelValue: Array,
});

const emit = defineEmits(["update:modelValue"]);

const fields = ref(props.modelValue || []);

const addField = () => {
    fields.value.push({
        field_key: "",
        label: "",
        extraction_method: "regex",
        extraction_config: {},
        transformations: [],
        validation_rules: [],
        fallback_value: "N/A",
        required: false,
        sort_order: fields.value.length,
    });
};

const removeField = (index) => {
    fields.value.splice(index, 1);
};

// Watch for changes and emit
watch(
    fields,
    (newFields) => {
        emit("update:modelValue", newFields);
    },
    { deep: true }
);
</script>
```

### Phase 5: Migration & Seeding

#### Step 5.1: Create Migration Seeder

```php
// database/seeders/EmailHandlerSeeder.php
class EmailHandlerSeeder extends Seeder
{
    public function run()
    {
        // Sasol Request Approval Handler
        $handler1 = EmailHandler::create([
            'name' => 'Sasol Request Approval',
            'is_enabled' => true,
            'priority' => 1,
            'detection_conditions' => [
                'from_emails' => ['jaco.ferreira@sasol.com', 'Jaco.Ferreira@sasol.com', 'zenzele@sasol.com'],
                'subject_patterns' => ['Action Required | Request approval']
            ],
            'extraction_config' => [
                'content_parser' => 'mixed'
            ],
            'message_config' => [
                'bot_token_config' => 'app.telegram_sasol_bot_token',
                'chat_id_config' => 'app.telegram_sasol_chat_id'
            ],
            'processing_rules' => [
                'mark_as_read' => true,
                'stop_on_match' => true
            ]
        ]);

        // Add fields for this handler
        EmailHandlerField::create([
            'email_handler_id' => $handler1->id,
            'field_key' => 'task_id',
            'label' => 'Task ID',
            'extraction_method' => 'regex',
            'extraction_config' => [
                'pattern' => '/Task ID:\\s*(\\d+)/i',
                'group' => 1
            ],
            'required' => true,
            'sort_order' => 1
        ]);

        EmailHandlerField::create([
            'email_handler_id' => $handler1->id,
            'field_key' => 'summary',
            'label' => 'Summary',
            'extraction_method' => 'regex',
            'extraction_config' => [
                'pattern' => '/Summary:\\s*(.+)/i',
                'group' => 1
            ],
            'transformations' => [
                ['type' => 'trim']
            ],
            'sort_order' => 2
        ]);

        // Add template
        EmailHandlerTemplate::create([
            'email_handler_id' => $handler1->id,
            'template_type' => 'telegram',
            'template_content' => "*Hard Barrier and Resource Allocation*\n\n*{subject}*\n*Task ID:* {task_id}\n*Summary:* {summary}\n*Description:* {description}\n*Link:* {link}\n",
            'template_variables' => ['subject', 'task_id', 'summary', 'description', 'link']
        ]);

        // Repeat for other handlers...
    }
}
```

### Phase 6: Testing & Validation

#### Step 6.1: Unit Tests

```php
// tests/Unit/Services/DataExtractionServiceTest.php
class DataExtractionServiceTest extends TestCase
{
    public function test_extracts_regex_fields()
    {
        $service = new DataExtractionService();

        $fields = [
            [
                'field_key' => 'task_id',
                'extraction_method' => 'regex',
                'extraction_config' => [
                    'pattern' => '/Task ID:\\s*(\\d+)/i',
                    'group' => 1
                ],
                'fallback_value' => 'N/A'
            ]
        ];

        $body = "Task ID: 12345\nSummary: Test task";
        $message = $this->createMockMessage();

        $result = $service->extractFields($fields, $message, $body);

        $this->assertEquals('12345', $result['task_id']);
    }

    public function test_applies_transformations()
    {
        $service = new DataExtractionService();

        $fields = [
            [
                'field_key' => 'description',
                'extraction_method' => 'regex',
                'extraction_config' => [
                    'pattern' => '/Description:\\s*(.+)/i',
                    'group' => 1
                ],
                'transformations' => [
                    ['type' => 'truncate', 'options' => ['max_length' => 10]]
                ],
                'fallback_value' => 'N/A'
            ]
        ];

        $body = "Description: This is a very long description that should be truncated";
        $message = $this->createMockMessage();

        $result = $service->extractFields($fields, $message, $body);

        $this->assertEquals('This is a v...', $result['description']);
    }
}
```

#### Step 6.2: Feature Tests

```php
// tests/Feature/EmailHandlerManagementTest.php
class EmailHandlerManagementTest extends TestCase
{
    public function test_can_create_email_handler()
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $response = $this->actingAs($user)->post(route('email-handlers.store'), [
            'name' => 'Test Handler',
            'detection_conditions' => [
                'from_emails' => ['test@example.com'],
                'subject_patterns' => ['Test Subject']
            ],
            'fields' => [
                [
                    'field_key' => 'test_field',
                    'label' => 'Test Field',
                    'extraction_method' => 'regex',
                    'extraction_config' => [
                        'pattern' => '/Test:\\s*(.+)/i',
                        'group' => 1
                    ]
                ]
            ],
            'template_content' => '*{subject}*\n\nTest: {test_field}',
            'message_config' => [
                'bot_token_config' => 'app.telegram_test_bot_token',
                'chat_id_config' => 'app.telegram_test_chat_id'
            ]
        ]);

        $response->assertRedirect(route('email-handlers.index'));
        $this->assertDatabaseHas('email_handlers', ['name' => 'Test Handler']);
    }
}
```

### Phase 7: Deployment & Rollback

#### Step 7.1: Deployment Steps

```bash
# 1. Run migrations
php artisan migrate

# 2. Seed existing handlers
php artisan db:seed --class=EmailHandlerSeeder

# 3. Test the new system (run in parallel with old system)
php artisan email:monitor-ra-support-email --dry-run

# 4. Switch to new system
# Update command to use new service
# Remove old handler files after verification

# 5. Deploy frontend
npm run build
php artisan config:cache
php artisan route:cache
```

#### Step 7.2: Rollback Plan

```bash
# If issues arise, rollback migrations
php artisan migrate:rollback --step=3

# Restore old command version
git checkout HEAD~1 app/Console/Commands/MonitorRASupportEmail.php

# Clear caches
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

## Benefits & Impact

### Technical Benefits

-   **Maintainability**: No code changes needed for new handlers
-   **Flexibility**: Support for different email formats without code changes
-   **Testability**: Easy to test extraction logic with different inputs
-   **Performance**: Efficient field extraction with caching options
-   **Scalability**: Handle multiple email accounts and handler types

### Business Benefits

-   **User Empowerment**: Non-technical users can configure email processing
-   **Rapid Deployment**: Add new handlers without development cycles
-   **Error Reduction**: Validation prevents misconfigurations
-   **Monitoring**: Better visibility into email processing success/failure
-   **Customization**: Each client can have tailored email processing

### Risk Mitigation

-   **Backward Compatibility**: Old handlers continue working during transition
-   **Gradual Migration**: Migrate handlers one at a time
-   **Comprehensive Testing**: Unit and integration tests for all components
-   **Monitoring**: Detailed logging and error tracking
-   **Rollback Plan**: Quick rollback if issues arise

## Success Metrics

-   **Functionality**: All existing email processing continues working
-   **Performance**: No degradation in processing speed
-   **Usability**: Admin users can create/edit handlers without help
-   **Reliability**: Reduced error rates in email processing
-   **Maintainability**: New handlers added without code deployments

This implementation plan provides a comprehensive roadmap for transforming the email monitoring system from hardcoded logic to a dynamic, user-manageable solution.
