# BeaconX API Documentation

## Overview

The BeaconX API allows external monitoring systems to report health metrics to WatchTowerX. This enables real-time monitoring of system resources and workload status.

## Authentication

All requests must include the `X-Beacon-Token` header with a valid API token from an enabled monitored system.

**Requirements:**

- The monitored system must exist in the database
- The system must have BeaconX monitoring enabled
- The API token must match exactly

```bash
curl -X POST /v1/report \
  -H "X-Beacon-Token: your-api-token-here" \
  -H "Content-Type: application/json" \
  -d @beacon-data.json
```

## Endpoint

### POST /v1/report

Receives health metrics from BeaconX monitoring agents.

## Request Format

### Headers

- `X-Beacon-Token`: Required. API token for authentication
- `Content-Type`: `application/json`

### Body Parameters

```json
{
    "system": {
        "ram": 67.8,
        "disk": 23.4,
        "cpu": 45.5
    },
    "workload": {
        "failed_jobs": 2
    }
}
```

### Field Specifications

| Field                  | Type    | Required | Range | Description                           |
| ---------------------- | ------- | -------- | ----- | ------------------------------------- |
| `system.ram`           | number  | Yes      | 0-100 | RAM usage percentage                  |
| `system.disk`          | number  | Yes      | 0-100 | Disk usage percentage                 |
| `system.cpu`           | number  | No       | 0-100 | CPU usage percentage (defaults to 0)  |
| `workload.failed_jobs` | integer | No       | ≥0    | Number of failed jobs (defaults to 0) |

## Response Format

### Success Response (200 OK)

```json
{
    "status": "signal_received"
}
```

### Error Responses

#### 401 Unauthorized - Invalid Token

```json
{
    "message": "Beacon not recognized"
}
```

#### 422 Unprocessable Entity - Validation Error

```json
{
    "message": "Invalid data format",
    "errors": {
        "system.ram": ["The system.ram field is required."],
        "system.cpu": ["The system.cpu field must not be greater than 100."]
    }
}
```

#### 500 Internal Server Error - Processing Error

```json
{
    "message": "Failed to process beacon data",
    "error": "Internal server error"
}
```

## Setup Instructions

1. **Enable BeaconX Monitoring**: In WatchTowerX, edit a monitored system and enable "BeaconX monitoring"
2. **Generate API Token**: The API token is automatically generated and displayed in the system details
3. **Configure BeaconX Agent**: Set the agent to POST to `/v1/report` with the API token header

## Data Storage

- Health metrics are stored in the `health_logs` table
- Server status is updated to "Up" and `last_beacon_at` timestamp is set
- Failed jobs count is stored in the `meta_data` JSON field

## Error Handling

- Invalid data formats return detailed validation errors
- Authentication failures return 401 status
- Database errors are logged and return 500 status
- All errors include appropriate HTTP status codes

## Rate Limiting

Currently no rate limiting is implemented. Consider implementing if needed for production use.

## Security Considerations

- API tokens should be kept secure and rotated regularly
- Only enabled monitored systems can receive beacon data
- All requests are validated for proper data types and ranges
- Errors are logged for monitoring and debugging
