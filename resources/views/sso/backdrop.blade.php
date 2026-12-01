<canvas id="net" aria-hidden="true"></canvas>
<div class="glow" aria-hidden="true"></div>
<script>
(function () {
    var cv = document.getElementById('net'), cx = cv.getContext('2d'), still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    var W, H, dpr, pts = [], mouse = { x: -999, y: -999 }, rgb = '79,70,229';

    function color() { rgb = getComputedStyle(document.documentElement).getPropertyValue('--dot').trim() || rgb; }
    function size() {
        dpr = Math.min(window.devicePixelRatio || 1, 2); W = innerWidth; H = innerHeight;
        cv.width = W * dpr; cv.height = H * dpr; cx.setTransform(dpr, 0, 0, dpr, 0, 0);
        var n = Math.min(W < 640 ? 38 : 90, Math.round(W * H / 14000)); pts = [];
        for (var i = 0; i < n; i++) pts.push({ x: Math.random() * W, y: Math.random() * H, vx: (Math.random() - .5) * .35, vy: (Math.random() - .5) * .35, r: Math.random() * 1.4 + .9 });
    }
    function frame() {
        cx.clearRect(0, 0, W, H);
        var L = 125, M = 170, i, j, p, q, dx, dy, d, a;
        for (i = 0; i < pts.length; i++) {
            p = pts[i];
            if (!still) {
                p.x += p.vx; p.y += p.vy;
                if (p.x < 0 || p.x > W) p.vx *= -1;
                if (p.y < 0 || p.y > H) p.vy *= -1;
                dx = mouse.x - p.x; dy = mouse.y - p.y; d = Math.sqrt(dx * dx + dy * dy);
                if (d < M && d > 1) { p.x += dx / d * .35; p.y += dy / d * .35; } // tertarik pelan ke penunjuk
            }
            for (j = i + 1; j < pts.length; j++) {
                q = pts[j]; dx = p.x - q.x; dy = p.y - q.y; d = dx * dx + dy * dy;
                if (d < L * L) { a = (1 - Math.sqrt(d) / L) * .35; cx.strokeStyle = 'rgba(' + rgb + ',' + a + ')'; cx.lineWidth = 1; cx.beginPath(); cx.moveTo(p.x, p.y); cx.lineTo(q.x, q.y); cx.stroke(); }
            }
            dx = mouse.x - p.x; dy = mouse.y - p.y; d = Math.sqrt(dx * dx + dy * dy);
            if (d < M) { a = (1 - d / M) * .8; cx.strokeStyle = 'rgba(' + rgb + ',' + a + ')'; cx.lineWidth = 1.2; cx.beginPath(); cx.moveTo(p.x, p.y); cx.lineTo(mouse.x, mouse.y); cx.stroke(); }
            cx.fillStyle = 'rgba(' + rgb + ',.85)'; cx.beginPath(); cx.arc(p.x, p.y, p.r, 0, 6.2832); cx.fill();
        }
        if (!still && !document.hidden) requestAnimationFrame(frame);
    }
    function move(x, y) { mouse.x = x; mouse.y = y; document.documentElement.style.setProperty('--mx', x + 'px'); document.documentElement.style.setProperty('--my', y + 'px'); if (still) frame(); }
    addEventListener('pointermove', function (e) { move(e.clientX, e.clientY); }, { passive: true });
    addEventListener('pointerleave', function () { mouse.x = mouse.y = -999; });
    addEventListener('touchend', function () { mouse.x = mouse.y = -999; }, { passive: true });
    addEventListener('resize', function () { size(); if (still) frame(); });
    document.addEventListener('visibilitychange', function () { if (!document.hidden && !still) requestAnimationFrame(frame); });
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', color);
    color(); size(); frame();
})();
</script>
