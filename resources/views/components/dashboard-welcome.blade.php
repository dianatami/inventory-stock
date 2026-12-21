<section class="overview-welcome" aria-label="Ringkasan operasional">
    <div class="overview-welcome-copy">
        <span class="overview-eyebrow">{{ $eyebrow ?? 'RINGKASAN OPERASIONAL' }}</span>
        <h2>Selamat datang, {{ $name }}!</h2>
        <p>{{ $description }}</p>
    </div>
    <div class="overview-clock" data-dashboard-clock aria-label="Waktu Jakarta">
        <span class="overview-clock-icon" aria-hidden="true"><svg class="interface-icon"><use href="#icon-clock"/></svg></span>
        <div>
            <time class="overview-clock-time" data-dashboard-time>--:--:--</time>
            <span class="overview-clock-date" data-dashboard-date>Memuat tanggal...</span>
        </div>
        <span class="overview-clock-zone">WIB</span>
    </div>
</section>