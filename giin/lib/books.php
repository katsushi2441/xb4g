<?php
/**
 * 国会トラッカーのテーマを読み解く電子書籍（X-Direct Kurage Mind）の紹介枠（2026-12-17）。
 *
 * 本の設定は data/books.json（slug・題名・副題・URL・表紙・紹介文・trackers）。
 * - トラッカーのページ: trackers にそのテーマが入っている本を出す
 * - 議員のページ: その本のトラッカーで、その議員が質疑（kind=q）したことがあれば出す
 * 本を足すときは books.json に1件足すだけでよい（コードは変えない）。
 * giin（議員の slug の配列）を書いた本は、そのテーマで質疑した議員全員ではなく、書いた議員のページにだけ出す
 * （例: 年収の壁の本は玉木議員を軸にした本なので、質疑した200人超のページには出さない・2026-12-17）。
 */

function g_books(): array
{
    static $b = null;
    if ($b === null) {
        $f = __DIR__ . '/../data/books.json';
        $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        $b = is_array($j) ? array_values(array_filter($j, fn($x) => is_array($x) && !empty($x['url']) && !empty($x['title']))) : [];
    }
    return $b;
}

function g_books_for_tracker(string $key): array
{
    return array_values(array_filter(g_books(), fn($b) => in_array($key, (array)($b['trackers'] ?? []), true)));
}

function g_books_for_giin(int $giinId): array
{
    if ($giinId <= 0 || !defined('G_HAS_TRACKER') || !G_HAS_TRACKER) { return []; }
    $out = [];
    foreach (g_books() as $b) {
        if (isset($b['giin']) && is_array($b['giin'])) {
            $slug = g_val('SELECT slug FROM ' . (function_exists('g_gall') ? g_gall() : 'giin') . ' WHERE id=?', [$giinId]);
            if ($slug !== null && in_array((string)$slug, $b['giin'], true)) { $out[] = $b; }
            continue;
        }
        $ts = array_values(array_filter((array)($b['trackers'] ?? []), 'is_string'));
        if (!$ts) { continue; }
        $ph = implode(',', array_fill(0, count($ts), '?'));
        $hit = g_val("SELECT 1 FROM tracker_speech WHERE giin_id=? AND kind='q' AND tracker IN ($ph) LIMIT 1", array_merge([$giinId], $ts));
        if ($hit) { $out[] = $b; }
    }
    return $out;
}

/** 表紙・題名・副題・紹介文・本へのリンクの1枠。$ref は計測の目印（#ref= で付ける） */
function g_book_box(array $b, string $ref, string $note = ''): string
{
    $href = (string)$b['url'] . '#ref=' . rawurlencode($ref);
    $t = (string)$b['title'] . (!empty($b['subtitle']) ? '｜' . $b['subtitle'] : '');
    return '<aside class="panel" style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap;margin:18px 0">'
         . (!empty($b['cover']) ? '<a href="' . g_e($href) . '" style="flex:0 0 120px"><img src="' . g_e((string)$b['cover']) . '" alt="' . g_e('電子書籍『' . $b['title'] . '』の表紙') . '" width="120" loading="lazy" style="width:120px;height:auto;display:block;border:1px solid #d6dde3;border-radius:6px"></a>' : '')
         . '<div style="flex:1 1 240px;min-width:0">'
         . '<p class="kick" style="margin:0 0 4px">電子書籍</p>'
         . '<p style="margin:0 0 6px;font-weight:700;font-size:16px;line-height:1.5"><a href="' . g_e($href) . '">『' . g_e((string)$b['title']) . '』</a>'
         . (!empty($b['subtitle']) ? '<br><span style="font-weight:400;font-size:14px">' . g_e((string)$b['subtitle']) . '</span>' : '') . '</p>'
         . (!empty($b['lead']) ? '<p style="margin:0 0 6px;font-size:14px;line-height:1.8">' . g_e((string)$b['lead']) . '</p>' : '')
         . ($note !== '' ? '<p class="note" style="margin:0 0 6px">' . g_e($note) . '</p>' : '')
         . '<p class="note" style="margin:0 0 6px">公開されている国会会議録をもとに、このサイトを運営する株式会社エクスブリッジがまとめた本です。議員本人や事務所、政党が作ったもの・認めたものではありません。</p>'
         . '<p style="margin:0;font-size:14px"><a href="' . g_e($href) . '">本の紹介ページを見る</a>'
         . '<br><span class="note" style="word-break:break-all">' . g_e((string)$b['url']) . '</span></p>'
         . '</div></aside>';
}
