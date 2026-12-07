# CPU, GPU, RAM, and disk requirements

| Resource | Initial local/staging baseline | Measured result |
| --- | --- | --- |
| CPU | 4 cores minimum; 8 recommended | NOT MEASURED |
| RAM | 8 GB minimum; 16 GB recommended with Docker/MiniLM | NOT MEASURED |
| GPU | Not required; classifier/FAISS/MiniLM use CPU baseline | NOT MEASURED |
| Disk | 20–30 GB free for dependencies, Docker images, model cache, and DB volume | NOT MEASURED |

The project uses a hosted OpenAI API only when separately configured on Laravel;
it does not need a GPU for the local classifier/RAG baseline. Measure real CPU,
RAM, disk, and container memory only during an approved local/staging run.
