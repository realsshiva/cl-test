<?php
// cpreview.php - the picture of a custom cake on the staff pages (Kiosk Counter, Order Pending),
// drawn by assets/builder/cakedraw.js exactly as the Cake Builder showed it to the customer.
//
//   kioskCakePreview($line['preview']);    where the picture goes (one per custom cake)
//   kioskCakePreviewScripts();             once, before the closing body tag
//
// $preview comes from kioskOrderLines() (kioskCustomPreview() in coptions.php); null draws nothing.
require_once __DIR__ . '/coptions.php';

function kioskCakePreview(?array $preview): void
{
    if ($preview === null) {
        return;
    }
    $GLOBALS['kioskCakePreviewUsed'] = true;
    $json = json_encode($preview, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    ?>
    <figure class="ks-cake">
        <svg class="cb-cake" viewBox="0 0 400 360" role="img" aria-label="The cake as the customer designed it"
             data-cake="<?= htmlspecialchars((string) $json, ENT_QUOTES, 'UTF-8') ?>"></svg>
        <?php if ($preview['photoUrl'] !== null): ?>
            <figcaption>
                <a href="<?= htmlspecialchars((string) $preview['photoUrl'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Open the customer's photo</a>
                <span>to be printed on top</span>
            </figcaption>
        <?php elseif (!empty($preview['design']['photo'])): ?>
            <figcaption><span>The customer's photo file is missing.</span></figcaption>
        <?php endif; ?>
    </figure>
    <?php
}

function kioskCakePreviewScripts(): void
{
    if (empty($GLOBALS['kioskCakePreviewUsed'])) {
        return;
    }
    $asset = static fn(string $file): string => CAKE_BUILDER_URL . $file . '?v=' . (@filemtime(CAKE_BUILDER_DIR . '/' . $file) ?: 1);
    $renders = json_encode(cakeRenders(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    readfile(CAKE_BUILDER_DIR . '/cake-sprite.svg');
    ?>
    <link rel="stylesheet" href="<?= htmlspecialchars($asset('vendor/cake-fonts.css'), ENT_QUOTES, 'UTF-8') ?>">
    <script type="application/json" id="cake-renders"><?= $renders ?></script>
    <script src="<?= htmlspecialchars($asset('cakedraw.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <script>
        (() => {
            const hex = (value) => (/^#[0-9A-F]{6}$/.test(value || '') ? value : '');
            CakeDraw.init(JSON.parse(document.getElementById('cake-renders').textContent));
            const draws = Array.from(document.querySelectorAll('svg[data-cake]')).map((svg) => {
                const cake = JSON.parse(svg.dataset.cake);
                const design = cake.design;
                const base = hex(design.base);
                const base2 = design.style !== 'solid' ? hex(design.base2) : '';
                CakeDraw.applyColors(svg, {
                    base, accent: hex(design.accent), base2,
                    trim: hex(design.trim), side: hex(design.side), board: hex(design.board), drip: hex(design.drip), ink: hex(design.ink),
                    // The message sits on the top tier: in the second color for two-tone tiers, mid-fade for ombre.
                    inkOn: design.style === 'tiers' ? base2 : design.style === 'ombre' && base2 ? CakeDraw.mix(base, base2, 0.5).toUpperCase() : '',
                });
                return () => CakeDraw.drawCake(svg, {
                    shape: cake.shape, tiers: cake.tiers, size: cake.size, finish: cake.finish, finish2: design.finish2 || '',
                    toppings: design.toppings || [], message: cake.message,
                    style: base2 ? design.style : 'solid', piping: design.piping, dripTint: !!hex(design.drip), font: design.font,
                    sides: design.sides || [],
                    photo: cake.photoUrl && design.photo ? { src: cake.photoUrl, u: design.photo[1], v: design.photo[2], s: design.photo[3] } : null,
                    msg: { dx: design.msg[0], dy: design.msg[1], size: design.msg[2] },
                    items: design.items ? design.items.map(([k, u, v, s]) => ({ k, u, v, s })) : undefined,
                });
            });
            const drawAll = () => draws.forEach((draw) => draw());
            drawAll();
            // The message is sized for its font, so draw again once the web fonts have arrived.
            if (document.fonts && document.fonts.ready) document.fonts.ready.then(drawAll);
        })();
    </script>
    <?php
}
