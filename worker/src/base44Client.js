export class Base44Client {
  constructor(config, fetchImpl = fetch) {
    this.config = config;
    this.fetchImpl = fetchImpl;
  }

  async claim() {
    return this.request(this.config.claimPath, {
      method: 'POST',
      body: {
        worker_id: this.config.workerId,
        capabilities: {
          provider: 'bunny_stream',
          migration_mode: 'wasabi_url_fetch',
          max_resolution: '720p',
          keep_original: false,
          mp4_fallback: false,
          output_4k: false
        }
      }
    });
  }

  async heartbeat(jobId, payload) {
    return this.request(this.path(this.config.heartbeatPath, jobId), {
      method: 'POST',
      body: payload
    });
  }

  async complete(jobId, payload) {
    return this.request(this.path(this.config.completePath, jobId), {
      method: 'POST',
      body: payload
    });
  }

  async fail(jobId, payload) {
    return this.request(this.path(this.config.failPath, jobId), {
      method: 'POST',
      body: payload
    });
  }

  path(template, jobId) {
    return template.replace(':id', encodeURIComponent(jobId));
  }

  async request(path, { method = 'GET', body } = {}) {
    const response = await this.fetchImpl(`${this.config.baseUrl}${path}`, {
      method,
      headers: {
        authorization: `Bearer ${this.config.token}`,
        'content-type': 'application/json'
      },
      body: body == null ? undefined : JSON.stringify(body)
    });

    const text = await response.text();
    const parsed = text ? JSON.parse(text) : null;
    if (!response.ok) {
      const message = parsed?.error || parsed?.message || response.statusText;
      throw new Error(`Base44 ${method} ${path} failed: ${response.status} ${message}`);
    }
    return parsed;
  }
}
