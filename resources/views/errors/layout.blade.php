<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · Chorale Management</title>
    <style>
        @font-face{font-family:Figtree;font-weight:400;font-display:swap;src:url(/fonts/figtree-latin-400-normal.woff2) format("woff2")}@font-face{font-family:Figtree;font-weight:700;font-display:swap;src:url(/fonts/figtree-latin-700-normal.woff2) format("woff2")}*{box-sizing:border-box}body{margin:0;min-height:100vh;background:#f5fbfb;color:#14292c;font-family:Figtree,"Segoe UI",system-ui,sans-serif}.shell{min-height:100vh;display:grid;place-items:center;padding:24px}.card{width:min(100%,680px);padding:clamp(24px,6vw,48px);border:1px solid #d0dddd;border-radius:20px;background:#fff}.glow,.icon{display:none}.code{margin:0;color:#4e6061;font-size:.9rem;font-weight:600}h1{margin:24px 0 0;color:#0a6f78;font-size:clamp(1.8rem,5vw,2.4rem);font-weight:700;letter-spacing:-.015em;line-height:1.12}p{max-width:65ch;margin:18px 0 0;color:#4e6061;font-size:1rem;line-height:1.7}.actions{display:flex;flex-wrap:wrap;gap:12px;margin-top:30px}.button{display:inline-flex;align-items:center;justify-content:center;min-height:44px;border:1px solid #0a6f78;border-radius:24px;padding:10px 18px;background:#0a6f78;color:#fff;text-decoration:none;font-weight:600}.button.secondary{border-color:#b3c5c5;background:#fff;color:#0a6f78}.button{font-family:inherit;font-size:1rem}.button:focus-visible{outline:3px solid #0e7c86;outline-offset:4px}.help{margin-top:28px;padding-top:20px;border-top:1px solid #d0dddd;font-size:.85rem}
    </style>
</head>
<body>
<main class="shell">
    <section class="card" role="alert" aria-labelledby="error-title">
        <span class="glow" aria-hidden="true"></span>
        <p class="code">Erreur {{ $status }}</p>
        <div class="icon" aria-hidden="true">{{ $icon ?? '♪' }}</div>
        <h1 id="error-title">{{ $title }}</h1>
        <p data-error-message>{{ $message }}</p>
        <div class="actions">
            <a class="button" href="/">Revenir à l’accueil</a>
            <button class="button secondary" type="button" onclick="history.length > 1 ? history.back() : location.assign('/')">Page précédente</button>
        </div>
        <p class="help">Si le problème persiste, notez le code ci-dessus et transmettez-le au responsable de votre chorale.</p>
    </section>
</main>
</body>
</html>
