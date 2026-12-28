FROM python:3.13-slim

ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1
WORKDIR /app
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt \
    && groupadd -g 11032 projects && useradd -u 11032 -g projects projects \
    && install -d -o projects -g projects -m 0700 /data
COPY --chown=11032:11032 app.py schema.sql task-hierarchy.sql accounts.sql ./
COPY --chown=11032:11032 templates ./templates
COPY --chown=11032:11032 static ./static
USER 11032:11032
CMD ["gunicorn", "--bind=0.0.0.0:8000", "--workers=2", "--threads=2", "--access-logfile=-", "app:app"]
