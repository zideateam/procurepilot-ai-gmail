FROM python:3.12-slim
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1
RUN useradd --create-home --uid 10001 procurepilot
WORKDIR /app

COPY requirements.txt ./
RUN pip install --no-cache-dir -r requirements.txt

COPY --chown=procurepilot:procurepilot . .

RUN mkdir -p /opt/procurepilot-model-cache \
    && chown -R procurepilot:procurepilot /opt/procurepilot-model-cache

ENV HOME=/opt/procurepilot-model-cache
USER procurepilot

RUN python -m scripts.preload_model

EXPOSE 10000
CMD ["sh", "-c", "uvicorn app.main:app --host 0.0.0.0 --port ${PORT:-10000}"]