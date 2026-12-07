---
source_id: POL-BUDGET
version: '1.0'
effective_date: '2026-01-01'
tenant_ids: [1]
required_permissions: [policy.read]
---
# FICTIONAL demonstration policy: budget control

## Budget availability
Before submission, Laravel must compare the requested total with the available approved budget for the requesting department. A retrieval result is not a budget balance.

## Insufficient budget
If the available budget is lower than the requested total, keep the requisition in review or blocked status. Only an authorized finance user may decide the next action.
