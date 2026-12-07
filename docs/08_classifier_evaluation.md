# Phase 07 classifier evaluation

## Scope and honesty statement

This is an original project classifier trained with scikit-learn:
`Pipeline(TfidfVectorizer(ngram_range=(1,2)), LogisticRegression)`. It is not
a pretrained model. The committed training data contains **48 synthetic demo
rows only**. The numbers below are real outputs from the actual local run, but
they are **not real-world procurement accuracy** and must not be used as a
business-quality claim.

## Dataset and leakage controls

- Categories: IT Equipment, Office Supplies, Maintenance, Facilities, Travel,
  and Services.
- Schema: `text`, `category`, `language`, `source_group`, `split_group`, and
  `data_origin`; see [`ai-service/ml/DATASET_SCHEMA.md`](../ai-service/ml/DATASET_SCHEMA.md).
- All committed rows have `data_origin=synthetic_demo`.
- Split: deterministic `GroupShuffleSplit`, seed 42, 36 training rows from six
  groups and 12 held-out rows from `demo_batch_02` and `demo_batch_06`.
- The code asserts that no `split_group` appears in both training and held-out
  partitions. Four-fold `GroupKFold` runs only on the training partition.

## Actual local results

Environment: Python 3.12.10, scikit-learn 1.6.1, joblib 1.5.1. The saved
artifact, complete report, manifest, and confusion matrix are in
[`ai-service/artifacts/`](../ai-service/artifacts/).

| Measurement | Actual result |
| --- | ---: |
| Held-out accuracy | 0.5833 |
| Macro precision | 0.5000 |
| Macro recall | 0.5833 |
| Macro F1 | 0.5333 |
| Weighted precision | 0.5000 |
| Weighted recall | 0.5833 |
| Weighted F1 | 0.5333 |
| Held-out support | 12 rows; 2 per category |
| Training-only grouped CV macro F1 | 0.5556 mean; scores 0.4833, 0.7389, 0.5556, 0.4444 |

Held-out confusion matrix. Rows are actual class; columns are predicted class.

| Actual \ Predicted | IT | Office | Maintenance | Facilities | Travel | Services |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| IT Equipment | 1 | 1 | 0 | 0 | 0 | 0 |
| Office Supplies | 1 | 1 | 0 | 0 | 0 | 0 |
| Maintenance | 0 | 0 | 1 | 0 | 0 | 1 |
| Facilities | 0 | 1 | 1 | 0 | 0 | 0 |
| Travel | 0 | 0 | 0 | 0 | 2 | 0 |
| Services | 0 | 0 | 0 | 0 | 0 | 2 |

## Notable failures and limitations

- Facilities had held-out precision, recall, and F1 of 0.0 on two examples.
- IT Equipment and Office Supplies were confused with each other.
- One Maintenance example was predicted as Services.
- The tiny synthetic dataset makes results unstable; grouped CV scores range
  from 0.4444 to 0.7389.
- The classifier is advisory only. It cannot approve a requisition, write a
  business record, access Gmail, call OpenAI, or replace PHP validation and
  human approval.

## Reproduction commands

```powershell
cd ai-service
.\.venv\Scripts\python.exe -m ml.train --data data\procurement_categories_synthetic.csv --artifacts artifacts
.\.venv\Scripts\python.exe -m ml.evaluate --artifacts artifacts
.\.venv\Scripts\python.exe -m ml.infer --model artifacts\procurement_category_model.joblib --text "purchase network switches for the office"
```

For future real/anonymized training data, use reviewed labels, preserve lawful
provenance, group near-duplicates before splitting, report a newly measured
evaluation separately, and never overwrite this synthetic-only evidence.
