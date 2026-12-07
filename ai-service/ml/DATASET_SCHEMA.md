# Phase 07 dataset schema and labeling guidance

Every reviewed row must use these columns:

| Column | Meaning |
| --- | --- |
| `text` | Sanitized procurement description only; no token, email address, or private attachment binary. |
| `category` | One of: IT Equipment, Office Supplies, Maintenance, Facilities, Travel, Services. |
| `language` | BCP-47-style language tag such as `en` or `bn`. |
| `source_group` | The original request/template/source family used for audit and duplicate review. |
| `split_group` | A leakage-safe group. Near duplicates and one real request family must share this value. |
| `data_origin` | `synthetic_demo`, `anonymized_real`, or another reviewed source label. |

The committed fixture CSV is `synthetic_demo` only. It is suitable for a safe
portfolio demonstration, not a claim about production accuracy. For future
real data, remove direct identifiers, retain lawful provenance, have a reviewer
approve labels, and group all versions/near duplicates before splitting.
