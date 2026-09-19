export class BunnyClient {
  constructor(config, fetchImpl = fetch) {
    this.config = config;
    this.fetchImpl = fetchImpl;
  }

  async fetchVideo({ url, title, headers = {} }) {
    return this.request(`/library/${encodeURIComponent(this.config.libraryId)}/videos/fetch`, {
      method: 'POST',
      body: { url, headers, title }
    });
  }

  async getVideo(videoId) {
    return this.request(`/library/${encodeURIComponent(this.config.libraryId)}/videos/${encodeURIComponent(videoId)}`);
  }

  async listVideos({ search, page = 1, itemsPerPage = 100 } = {}) {
    const params = new URLSearchParams();
    params.set('page', String(page));
    params.set('itemsPerPage', String(itemsPerPage));
    if (search) params.set('search', search);

    return this.request(`/library/${encodeURIComponent(this.config.libraryId)}/videos?${params.toString()}`);
  }

  async request(path, { method = 'GET', body } = {}) {
    const response = await this.fetchImpl(`https://video.bunnycdn.com${path}`, {
      method,
      headers: {
        AccessKey: this.config.apiKey,
        accept: 'application/json',
        'content-type': 'application/json'
      },
      body: body == null ? undefined : JSON.stringify(body)
    });

    const text = await response.text();
    const parsed = text ? JSON.parse(text) : null;
    if (!response.ok) {
      const message = parsed?.message || parsed?.error || response.statusText;
      throw new Error(`Bunny ${method} ${path} failed: ${response.status} ${message}`);
    }
    return parsed;
  }
}

export function extractVideoId(fetchResponse) {
  return fetchResponse?.guid
    || fetchResponse?.videoId
    || fetchResponse?.video_id
    || fetchResponse?.id
    || fetchResponse?.data?.guid
    || fetchResponse?.data?.videoId
    || null;
}

export function isVideoReady(status) {
  const encodeProgress = Number(status?.encodeProgress ?? status?.EncodeProgress ?? 0);
  const statusValue = String(status?.status ?? status?.Status ?? '').toLowerCase();
  return encodeProgress >= 100 || ['ready', 'finished', 'encoded'].includes(statusValue);
}

export function isVideoFailed(status) {
  const statusValue = String(status?.status ?? status?.Status ?? '').toLowerCase();
  return ['failed', 'error'].includes(statusValue);
}
