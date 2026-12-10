@once
    <style>
        .kompre-ping-indicator {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            min-width: 68px;
            font-size: 13px;
            font-weight: 600;
            line-height: 1;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            user-select: none;
            color: inherit;
            opacity: .9;
        }

        .kompre-ping-dot {
            width: 8px;
            height: 8px;
            flex: none;
            border-radius: 9999px;
            background: #A4ABB8;
            transition: background-color .2s ease;
        }

        .kompre-ping-value {
            letter-spacing: .01em;
        }
    </style>
@endonce

<span
    x-data="{
        pingMs: null,
        pingState: 'loading',
        healthState: 'checking',
        pingTimer: null,
        healthTimer: null,
        pingController: null,
        healthController: null,
        pingInFlight: false,
        healthInFlight: false,
        visibilityHandler: null,
        async pingMeasure() {
            if (this.pingInFlight) return;

            this.pingInFlight = true;
            this.pingController = new AbortController();

            const timeout = setTimeout(() => {
                if (this.pingController) this.pingController.abort();
            }, 5000);

            const startedAt = performance.now();

            try {
                const response = await fetch('{{ rtrim(request()->getBaseUrl(), '/') }}/ping.php?t=' + Date.now(), {
                    method: 'GET',
                    cache: 'no-store',
                    credentials: 'omit',
                    headers: {
                        'Accept': 'text/plain'
                    },
                    signal: this.pingController.signal
                });

                const body = await response.text();

                if (!response.ok || response.redirected || body.trim() !== 'ok') {
                    throw new Error('Ping gagal');
                }

                const elapsed = Math.max(0, Math.round(performance.now() - startedAt));

                this.pingMs = elapsed;
                this.pingState = elapsed <= 100 ? 'good' : (elapsed <= 300 ? 'fair' : 'poor');
            } catch (error) {
                this.pingMs = null;
                this.pingState = 'offline';
            } finally {
                clearTimeout(timeout);
                this.pingInFlight = false;
                this.pingController = null;
            }
        },
        async healthCheck() {
            if (this.healthInFlight) return;

            this.healthInFlight = true;
            this.healthController = new AbortController();

            const timeout = setTimeout(() => {
                if (this.healthController) this.healthController.abort();
            }, 5000);

            try {
                const response = await fetch('{{ rtrim(request()->getBaseUrl(), '/') }}/up?t=' + Date.now(), {
                    method: 'GET',
                    cache: 'no-store',
                    credentials: 'omit',
                    headers: {
                        'Accept': 'text/plain'
                    },
                    signal: this.healthController.signal
                });

                if (!response.ok || response.redirected) {
                    throw new Error('Health check gagal');
                }

                this.healthState = 'ok';
            } catch (error) {
                this.healthState = 'failing';
            } finally {
                clearTimeout(timeout);
                this.healthInFlight = false;
                this.healthController = null;
            }
        },
        pingLabel() {
            if (this.pingState === 'offline') return 'Offline';
            if (this.healthState === 'failing') return 'Server terganggu';
            if (this.pingMs === null) return '-- ms';

            return this.pingMs + ' ms';
        },
        pingColor() {
            if (this.pingState === 'offline' || this.healthState === 'failing') {
                return '#DF1C41';
            }

            return {
                loading: '#A4ABB8',
                good: '#40C4AA',
                fair: '#FFBD4C',
                poor: '#DF1C41'
            }[this.pingState] || '#A4ABB8';
        },
        pingTitle() {
            if (this.pingState === 'offline') return 'Tidak dapat menghubungi server ujian';
            if (this.healthState === 'failing') return 'Server ujian tidak merespons dengan normal';

            return 'Latensi jaringan ke server ujian: ' + this.pingLabel();
        },
        init() {
            this.pingMeasure();
            this.healthCheck();

            this.pingTimer = setInterval(() => {
                if (!document.hidden) this.pingMeasure();
            }, 10000);

            this.healthTimer = setInterval(() => {
                if (!document.hidden) this.healthCheck();
            }, 30000);

            this.visibilityHandler = () => {
                if (!document.hidden) {
                    this.pingMeasure();
                    this.healthCheck();
                }
            };

            document.addEventListener('visibilitychange', this.visibilityHandler);
        },
        destroy() {
            clearInterval(this.pingTimer);
            clearInterval(this.healthTimer);
            document.removeEventListener('visibilitychange', this.visibilityHandler);

            if (this.pingController) this.pingController.abort();
            if (this.healthController) this.healthController.abort();
        }
    }"
    class="kompre-ping-indicator"
    :title="pingTitle()"
    aria-label="Latensi jaringan ke server ujian"
>
    <span class="kompre-ping-dot" :style="'background-color: ' + pingColor()" aria-hidden="true"></span>
    <span class="kompre-ping-value" x-text="pingLabel()">-- ms</span>
</span>
