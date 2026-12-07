FROM python:3.12-slim
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1
RUN useradd --create-home --uid 10001 procurepilot
WORKDIR /app
COPY requirements.txt ./
RUN pip install --no-cache-dir -r requirements.txt
COPY --chown=procurepilot:procurepilot . .
RUN mkdir -p /opt/procurepilot-model-cache \
    && chown -R procurepilot:procurepilot /opt/procurepilot-model-cache \
    && HOME=/opt/procurepilot-model-cache python scripts/preload_model.py
ENV HOME=/opt/procurepilot-model-cache
USER procurepilot
EXPOSE 8001
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8001"]
