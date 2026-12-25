<?php
/** 画面の枠。xb4g.com のライトテーマ（白＋ティール #0a9a8f ＋濃紺 #12202f）に合わせる。
 *  2026-09-17 に team-mir.ai を手本に作り直した（ミントの帯・大きな数字・丸いボタン・影つきカード）。ダークにはしない。 */
declare(strict_types=1);

// 設置ごとの設定。giin_config.php があればそれを使い、無ければ既定値。
// **定数は「その行が実行されたとき」に定義される**ので、ここで先に読む。
// G_APP: 'giin'（議員発言ログ・既定）か 'tracker'（Kurage 国会トラッカー単体。tracker_index.php が先に決める）
if (!defined('G_APP')) { define('G_APP', 'giin'); }
$__cfg = __DIR__ . '/../' . (G_APP === 'tracker' ? 'tracker_config.php' : 'giin_config.php');
if (is_file($__cfg)) { require $__cfg; }
if (!defined('G_BASE')) { define('G_BASE', G_APP === 'tracker' ? '' : '/giin'); }
if (!defined('G_SITE')) { define('G_SITE', G_APP === 'tracker' ? '国会トラッカー' : '国会議員 発言ログ'); }
// 単体の配布物では、設定が無ければ開かれたホストをそのまま使う（当社のドメインを焼き込まない）
if (!defined('G_HOST')) { define('G_HOST', G_APP === 'tracker'
    ? ((($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'))
    : 'https://xb4g.com'); }
if (!defined('G_GA4'))  { define('G_GA4',  ''); }   // 計測は giin_config.php で入れる

/** トップ直下で予約している語。議員の slug がここに当たらないよう守る。
 *  **const は「その行が実行されたとき」に定義される**ので、ルーティングを
 *  呼ぶより前に読み込まれるこのファイルに置く（index.php の下に書くと
 *  Undefined constant になる。2026-09-14 に踏んだ）。 */
const G_RESERVED = ['list', 'theme', 'party', 'compare', 'about', 'search', 'sitemap.xml',
                    'robots.txt', 'ogp.png', 'data', 'lib', 'scripts', 'tests', 'g', 't', 'mt',
                    'news', 'ai', 'tracker', 'senkyoku', 'bill', 'kokkai', 'flow'];

function g_url(string $p = ''): string { return G_BASE . '/' . ltrim($p, '/'); }
function g_abs(string $p = ''): string { return G_HOST . g_url($p); }

/** 移す先へ送る。**302を使う**（この作業場の決め事。301は使わない）。 */
function g_redirect(string $to): void
{
    header('Location: ' . $to, true, 302);
    echo '<a href="' . g_e($to) . '">移動しました</a>';
}

/** 構造化データ。**検索結果に出るパンくずは、URLではなくこれが決める。**
 *  URLはローマ字にしてコピペを壊さず、表示は日本語にする、という分担。 */
function g_jsonld(array $nodes): string
{
    return '<script type="application/ld+json">'
        . json_encode(['@context' => 'https://schema.org', '@graph' => $nodes],
                      JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . '</script>';
}

/** パンくず。[[表示名, パス], ...]（最後の1つは現在地） */
function g_crumbs(array $items): array
{
    $list = [];
    foreach ($items as $i => [$name, $path]) {
        $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name,
                   'item' => g_abs(ltrim($path, '/'))];
    }
    return ['@type' => 'BreadcrumbList', 'itemListElement' => $list];
}

function g_head(string $title, string $desc = '', string $path = '/', array $x = []): void
{
    // **サイト名を足して長くしすぎない。** 検索結果で表示されるのは全角30〜35字程度。
    // 実測語を先頭に置いた題名が、サイト名に押されて切れると意味が無い。
    // 30字を超えていたらサイト名を付けない（題名そのものがページを言い表している）。
    $full = $title === '' ? G_SITE
          : ((mb_strlen($title, "UTF-8") >= 22 || !empty($x['nosuffix'])) ? $title : $title . '｜' . G_SITE);   // 全国の論点のページ（トラッカー）に「愛知の」を付けない
    $can = g_abs(ltrim($path, '/'));
    // 全ページに「Xで共有」「コピー」を出すための控え（2026-10-23 ユーザー指示「発言ログ全ページにつけるべき」）。g_foot で使う
    $GLOBALS['g_cur'] = ['title' => $title !== '' ? $title : G_SITE, 'path' => ltrim($path, '/') . (($x['q'] ?? '') !== '' ? '?q=' . rawurlencode((string)$x['q']) : ''),
                         'noindex' => !empty($x['noindex'])];
    // ページを出し終わるまで溜めて、共有ボタンがまだ無ければ最初の見出しの直後に差し込む（g_share_fallback）
    if (empty($GLOBALS['g_ob'])) { ob_start(); $GLOBALS['g_ob'] = true; }
    // カードの見た目を変えたら版を上げる。X は同じ画像URLを数日覚えているので、URLを変えて読み直させる（2026-10-22 Kurage のブランディング）
    $img = (string)($x['image'] ?? g_abs('ogp.png'));
    if (str_contains($img, '/giin/')) { $img .= (str_contains($img, '?') ? '&' : '?') . 'b=k4'; }
    $x['image'] = $img;
    echo '<!DOCTYPE html><html lang="ja"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>' . g_e($full) . '</title>'
       . '<meta name="description" content="' . g_e($desc) . '">'
       . ($x['noindex'] ?? false ? '<meta name="robots" content="noindex">' : '')
       . '<link rel="canonical" href="' . g_e($can) . '">'
       . '<meta property="og:type" content="website">'
       . '<meta property="og:title" content="' . g_e($full) . '">'
       . '<meta property="og:description" content="' . g_e($desc) . '">'
       . '<meta property="og:url" content="' . g_e($can . '?b=k4') . '">'   // X は og:url でカードを覚えるので版を付ける（canonical はそのまま）
       . '<meta property="og:image" content="' . g_e($x['image'] ?? g_abs('ogp.png')) . '">'
       . '<meta property="og:image:width" content="1200">'
       . '<meta property="og:image:height" content="630">'
       . '<meta property="og:locale" content="ja_JP">'
       . '<meta name="twitter:card" content="summary_large_image">'
       . ($x['jsonld'] ?? '')
       // 計測は xb4g.com 本体と同じものを使う（GA4 と kurage の simpletrack）
       . (G_GA4 !== ''
          ? '<script async src="https://www.googletagmanager.com/gtag/js?id=' . G_GA4 . '"></script>'
            . '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}'
            . 'gtag(\'js\',new Date());gtag(\'config\',\'' . G_GA4 . '\');</script>'
          : '')
       . '<link rel="preconnect" href="https://fonts.googleapis.com">'
       . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
       . '<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+JP:wght@400;700;900&display=swap" rel="stylesheet">'
       . '<style>' . g_css() . '</style></head><body>';
    // 見た目は team-mir.ai を手本にしたライトテーマ（白＋ミントの帯＋大きな数字）。色は xb4g のティール。
    $nav = G_APP === 'tracker' ? [['tracker', 'テーマ一覧'], ['about', 'このサイトについて']] : [['list', '議員一覧'], ['theme', 'ことがら'], ['tracker', '国会トラッカー'], ['bill', '法案'], ['senkyoku', '選挙区'], ['news', '最近の動き'],
            ['ai', 'AI特集'], ['flow', '政策の流れ'], ['compare', 'ことがら×議員'], ['about', 'このサイトについて']];
    if (G_APP === 'giin' && !(defined('G_HAS_TRACKER') && G_HAS_TRACKER)) {
        $nav = array_values(array_filter($nav, fn($n) => $n[0] !== 'tracker'));
    }
    if (G_APP === 'giin' && function_exists('g_sk_ready') && !g_sk_ready()) {
        $nav = array_values(array_filter($nav, fn($n) => $n[0] !== 'senkyoku'));
    }
    $cur = trim($path, '/');
    $navh = '';
    foreach ($nav as [$p, $label]) {
        $on = $cur === $p || strpos($cur, $p . '/') === 0;
        $navh .= '<a href="' . g_url($p) . '"' . ($on ? ' class="on"' : '') . '>' . $label . '</a>';
    }
    // 運営会社の帯（2026-10-03）。左に社名とロゴ、右に AI-IT顧問・AI-SNS顧問・代理店募集・kappstore。xb4g.com でだけ出す
    if ((($_SERVER['HTTP_HOST'] ?? '') === 'xb4g.com')) {
        $r = 'giin-corpbar';
        echo '<div class="corpbar"><div class="inner">'
           . '<a class="cb-co" href="https://exbridge.jp/?ref=' . $r . '"><img src="https://exbridge.jp/images/logo-mark-128.png" width="20" height="20" alt="">株式会社エクスブリッジ</a>'
           . '<nav class="cb-links" aria-label="運営会社">'
           . '<a href="https://exbridge.jp/ai-it-komon.html?ref=' . $r . '">AI-IT顧問</a>'
           . '<a href="https://exbridge.jp/ai-sns-komon.html?ref=' . $r . '">AI-SNS顧問</a>'
           . '<a href="https://kurage.exbridge.jp/reseller.html?ref=' . $r . '">代理店募集</a>'
           . '<a href="https://kappstore.exbridge.jp/?ref=' . $r . '">Kurage App Store</a>'
           . '</nav></div></div>';
    }
    echo '<header class="site"><div class="inner">'
       . (G_APP === 'tracker'
          ? '<a class="brand" href="' . g_url('') . '"><img class="mark" src="' . g_url('img/kurage-mascot-128.png') . '" width="34" height="38" alt="Kurage"><span><b class="kg">Kurage</b> ' . g_e(G_SITE)
            . '<small>テーマごとに、だれが質問し、政府が何と答えたか</small></span></a>' . '<a class="snsbtn" href="https://exbridge.jp/ai-sns-komon.html#ref=' . (G_APP === 'tracker' ? 'tracker' : 'giin') . '-head-sns-komon">AI-SNS顧問</a>'
          // トラッカーのページでは、ヘッダーの名前も「国会トラッカー」に切り替える（2026-10-23 ユーザー「発言ログと国会トラッカーの切り分けがよくわからない」）
          : (str_starts_with(ltrim($path, '/'), 'flow')
             ? '<a class="brand" href="' . g_url('flow') . '"><img class="mark" src="' . g_url('img/kurage-mascot-128.png') . '" width="34" height="38" alt="Kurage"><span><b class="kg">Kurage</b> 政策の流れトラッカー'
               . '<small>会議・予算・採択・評価を、公表資料でつなぐ</small></span></a>'
          : (str_starts_with(ltrim($path, '/'), 'tracker')
             ? '<a class="brand" href="' . g_url('tracker') . '"><img class="mark" src="' . g_url('img/kurage-mascot-128.png') . '" width="34" height="38" alt="Kurage"><span><b class="kg">Kurage</b> 国会トラッカー'
               . '<small>テーマごとに、だれが質問し、政府が何と答えたか</small></span></a>'
             : '<a class="brand" href="' . g_url('') . '"><img class="mark" src="' . g_url('img/kurage-mascot-128.png') . '" width="34" height="38" alt="Kurage"><span><b class="kg">Kurage</b> ' . g_e(G_SITE)
               . '<small>全国の国会議員が、国会で何を話したか</small></span></a>'))
            . '<form class="q" action="' . g_url('search') . '"><input type="search" name="q" '
            . 'value="' . g_e($x['q'] ?? '') . '" placeholder="議員名、またはことばで探す（例: 玉木雄一郎、年収の壁）">'
            . '<button>探す</button></form>' . '<a class="snsbtn" href="https://exbridge.jp/ai-sns-komon.html#ref=' . (G_APP === 'tracker' ? 'tracker' : 'giin') . '-head-sns-komon">AI-SNS顧問</a>')
       . '<nav class="gnav" aria-label="サイト内">' . $navh . '</nav>'
       . '</div></header><main class="wrap">';
}

/** そのページ用の共有ボタンがまだ出ていなければ、最初の見出し（h1）の直後に差し込む（全ページ共通・2026-10-23）。
 *  最初はフッターの前に出していたが「ないよ。全部つけろよ」＝下では見つからない。見出しのすぐ下に置く */
function g_share_fallback(): void
{
    $c = $GLOBALS['g_cur'] ?? null;
    $html = !empty($GLOBALS['g_ob']) ? (string)ob_get_clean() : '';
    $GLOBALS['g_ob'] = false;
    // 例外を作らない（「全部つけろ」2026-10-23）。出さないのは存在しないページ（404）だけ
    if (empty($GLOBALS['g_shared']) && $c && http_response_code() !== 404 && function_exists('g_share_bar')) {
        $box = g_share_bar($c['title'] . '｜' . G_SITE, $c['path'], 'page');
        // 見出しを囲む枠（hero）の中に割り込ませない。h1 が section の中なら、その section を閉じた直後に置く
        $h = strpos($html, '</h1>');
        if ($h === false) { $html .= $box; }
        else {
            $open = strrpos(substr($html, 0, $h), '<section');
            $close = strpos($html, '</section>', $h);
            $at = ($open !== false && $close !== false && strpos(substr($html, $open, $h - $open), '</section>') === false) ? $close + 10 : $h + 5;
            $html = substr($html, 0, $at) . $box . substr($html, $at);
        }
    }
    // 右の列（PRの動画の枠と災害系デモ）も全ページに（2026-10-23 ユーザー「全ページこのレイアウトでいいんじゃないの？」）。
    // まだ2列になっていないページだけ、<main> の中身を右の列で囲む。相談先を先に出すページ（g_noside）と404は1列のまま
    if (($_SERVER['HTTP_HOST'] ?? '') === 'xb4g.com' && $c && !str_contains($html, 'class="g-cols"') && empty($GLOBALS['g_noside']) && http_response_code() !== 404) {
        $m = strpos($html, '<main class="wrap">');
        if ($m !== false) {
            $seg = explode('/', explode('?', (string)$c['path'])[0])[0];
            $ref = 'giin-' . (preg_match('/^[a-z0-9-]{1,40}$/', $seg) ? $seg : 'top') . '-side';
            $m += strlen('<main class="wrap">');
            $html = substr($html, 0, $m) . g_side_open($ref) . substr($html, $m) . g_side_close();
            // スマホでは右の列のCM枠が出ないので、共有の1行のすぐ後にCM枠を置く
            $sb = strpos($html, 'class="sharebar"');
            if ($sb !== false && ($e = strpos($html, '</div>', $sb)) !== false) {
                $html = substr($html, 0, $e + 6) . g_cm_sp($ref) . substr($html, $e + 6);
            } elseif (($e = strpos($html, '</section>', $m)) !== false) {   // 共有の1行が無いページ（議員ページ等）は見出しの枠の直後
                $html = substr($html, 0, $e + 10) . g_cm_sp($ref) . substr($html, $e + 10);
            }
        }
    }
    echo $html;
}

/** 「エクスブリッジについて」の欄（2026-11-03 ユーザー指示: 流入の多いページのフッターに会社概要と資本金）。
 *  正本は /home/kojima/work/kurage_web/exbridge-about.html。売っている製品なので、当社の xb4g.com で動いているときだけ出す */
function g_exb_about(string $ref): string
{
    if (($_SERVER['HTTP_HOST'] ?? '') !== 'xb4g.com') { return ''; }
    return '<section class="exb-about" style="max-width:1080px;margin:32px auto 0;padding:18px 16px 8px;border-top:1px solid #d6dde3;font-size:13.5px;line-height:1.75;color:#33414d;background:transparent;box-sizing:border-box;text-align:left"><h2 style="font-size:15px;line-height:1.5;margin:0 0 6px;color:#1f2d38;font-weight:700">エクスブリッジについて</h2><p style="margin:0 0 8px">このページは、名古屋のシステム開発会社・株式会社エクスブリッジが運営しています。AIを使って中小企業の業務システムを作り、保守契約・月額のシステム利用料・要件定義なしで使える買い切りの業務システムを <a href="https://kappstore.exbridge.jp/#ref=' . $ref . '">Kurage App Store</a> で販売しています。</p><dl style="display:grid;grid-template-columns:auto 1fr;gap:2px 12px;margin:0 0 8px"><dt style="font-weight:700">会社名</dt><dd style="margin:0">株式会社エクスブリッジ（EXBRIDGE, Inc.）</dd><dt style="font-weight:700">所在地</dt><dd style="margin:0">愛知県名古屋市瑞穂区内浜町34-9 305</dd><dt style="font-weight:700">設立</dt><dd style="margin:0">2004年4月</dd><dt style="font-weight:700">資本金</dt><dd style="margin:0">1億250万円</dd><dt style="font-weight:700">代表取締役</dt><dd style="margin:0">小嶋 篤</dd><dt style="font-weight:700">法人番号</dt><dd style="margin:0">4180001056508</dd><dt style="font-weight:700">事業</dt><dd style="margin:0">AIを使った業務システムの開発、Kurage App Store の運営、AI-IT顧問</dd></dl><p style="margin:0"><a href="https://exbridge.jp/profile.html#ref=' . $ref . '">会社概要</a>　<a href="https://exbridge.jp/vibeblog/2026-11-03-exbridge-yameta-3tsu-hoshu-getsugaku-youken.html#ref=' . $ref . '">エクスブリッジがやめた3つ</a>　<a href="https://exbridge.jp/ai-it-komon.html#ref=' . $ref . '">AI-IT顧問</a>　<a href="https://exbridge.jp/contact.php#ref=' . $ref . '">お問い合わせ</a></p></section>';
}

/**
 * 自社の PR の欄（電子書籍の本棚・AIシステム基盤の資料・サービスのカード）。全トラッカー共通（2026-12-25 ユーザー「他のトラッカーにも同じようにPRして」）。
 * 中身は kpayload/scripts/company-pr.ts から書き出した lib/company_pr.html（手で直さない）。当社の公開先（xb4g.com）でだけ出す
 */
function g_company_pr(string $ref): string
{
    if (($_SERVER['HTTP_HOST'] ?? '') !== 'xb4g.com') { return ''; }
    $f = __DIR__ . '/company_pr.html';
    if (!is_file($f)) { return ''; }
    $page = trim(preg_replace('~[^A-Za-z0-9_-]+~', '-', parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'), '-') ?: 'index';
    return '<div style="max-width:1080px;margin:24px auto 0;padding:0 16px;box-sizing:border-box">'
         . str_replace(['{REF}', '{PAGE}'], [$ref, $page], (string) file_get_contents($f)) . '</div>';
}

function g_foot(): void
{
    g_share_fallback();
    if (G_APP === 'tracker') { g_foot_tracker(); return; }
    $u = g_meta('updated_at'); $f = g_meta('range_from');
    echo '</main>' . g_company_pr('giin') . '<footer class="site"><div class="inner">'
       . '<p><b>出典</b>：国立国会図書館 国会会議録検索システム（発言本文・会議名・日付）／'
       . '衆議院 会派別議員一覧／参議院議員情報（smartnews-smri/house-of-councillors, MIT）。'
       . '本文の全文は各会議録でご確認ください。</p>'
       . '<p><b>このサイトについて</b>：要約・論評・賛否の判定は行いません。'
       . '機械的な抜粋と一次情報へのリンクだけを並べています。特定の政党・候補者を'
       . '支援する目的のサイトではありません。'
       . '収録の範囲は、いまの衆議院・参議院の議員全員（711人）です。'
       . '愛知の有権者の一票が当落に効く46人（衆議院 愛知1〜16区・比例東海ブロック・参議院 愛知県選挙区ほか）は、'
       . '本人の発信・ことがら・AIの考察までくわしく載せています。</p>'
       . '<p>収録期間 ' . g_e($f ?: '—') . ' 以降／最終更新 ' . g_e($u ?: '—')
       . '　<a href="' . g_url('about') . '">このサイトについて</a></p>'

       // 作っている会社。**議員ページの本文には商用の案内を挟まない。**
       // 収録している議員に売り込んでいるように見えると、この道具の中立が疑われる。
       // 出すのはフッターの一箇所だけにする。
       . '<div class="maker">'
       . '<a class="mk-logo" href="https://exbridge.jp/?ref=giin">'
       . '<img src="https://xb4g.com/images/logo-mark-64.png" alt="" width="40" height="40">'
       . '<span><b>株式会社エクスブリッジ</b><small>名古屋のAIシステム開発会社。'
       . 'このシステムを作っています</small></span></a>'
       . '<div class="mk-links">'
       // 国会トラッカーのページからは、国会トラッカーの商品へ（別の商品・2026-10-14）
       . (strpos((string)($_SERVER['REQUEST_URI'] ?? ''), '/tracker') !== false
          ? '<a href="https://kappstore.exbridge.jp/app.php?id=5447675118edd258#ref=giin-tracker">'
            . '国会トラッカーを買い切りで（550,000円税込・MIT・質疑カードつき）</a>'
          : '<a href="https://kappstore.exbridge.jp/app.php?id=dd868beae043026b#ref=giin">'
            . 'このシステムを買い切りで（550,000円税込・MIT・MCP同梱）</a>')
       . '<a href="https://exbridge.jp/solution/seiji-dantai/?ref=giin">'
       . '政治団体・後援会・議員事務所のITを業務ごとに安くする</a>'
       . '<a href="https://exbridge.jp/ai-it-komon.html?ref=giin">AI-IT顧問契約</a>'
       . '<a href="https://exbridge.jp/ai-sns-komon.html?ref=giin">AI-SNS顧問（X運用×HP×Webシステム）</a>'
       . '<a href="https://kappstore.exbridge.jp/?ref=giin">Kurage App Store</a>'
       . '<a href="https://xb4g.com/">エクスブリッジ 第4世代</a>'
       . '</div>'
       . '<p class="note" style="margin:8px 0 0">'
       . '当社は「政治活動の事務を安くする」範囲に限って支援します。'
       . '特定の政党・候補者を支援することはありません。'
       . '<b>発言の収録は、収録対象や取引先に左右されません</b>'
       . '（711人全員を同じ処理で取り込み、同じ規則で分類しています）。'
       . 'ただし公式サイトやSNSのリンクは手作業で足しているため、'
       . '<b>いまは' . (int)g_links_count() . '人ぶんしか入っていません。</b>'
       . '<a href="' . g_url('about') . '#links">なぜそうなっているか</a></p>'
       . '</div>'
       . g_exb_about('exb-about-giin')
       . '</div></footer>'
       . '<script>(function(){var s=document.createElement("script");'
       . 's.src="https://xb4g.com/simpletrack.php?url="+encodeURIComponent(location.href)'
       . '+"&ref="+encodeURIComponent(document.referrer);document.head.appendChild(s)})();</script>'
       // 計測の ref は #ref=… に置く（?ref= だと Google が ref ごとに別のURLとして拾い、評価が割れた。2026-10-10）。
       // 「#ayumi&ref=…」のときは、& の前の目印へ飛ぶ
       . '<script>(function(){var h=location.hash.slice(1),i=h.split("&")[0];if(i&&i.indexOf("ref=")!==0&&h.indexOf("ref=")>0){var e=document.getElementById(i);if(e){e.scrollIntoView();}}})();</script>'
       // 再販パートナー募集の枠（中身は kurage_web/partner-bar.js）。当社の公開先でだけ読む（配布版を置いたサイトからは当社へ通信しない）
       . ((($_SERVER['HTTP_HOST'] ?? '') === 'xb4g.com') ? '<script src="https://kurage.exbridge.jp/partner-bar.js" defer></script><script src="https://kurage.exbridge.jp/kpv_cm.js" defer></script>' : '')
       // ChatGPT などのAI検索から来た人の、Kurage App Store・exbridge.jp への移動を数える印（via=ai。2026-11-07）
       . '<script>(function(){try{var r=document.referrer||"",q=location.search||"";if(!/chatgpt\\.com|chat\\.openai\\.com|perplexity\\.ai|gemini\\.google\\.com|copilot\\.microsoft\\.com|claude\\.ai/.test(r)&&q.indexOf("utm_source=chatgpt.com")<0)return;document.querySelectorAll(\'a[href*="kappstore.exbridge.jp"],a[href^="https://exbridge.jp"]\').forEach(function(a){var h=a.getAttribute("href");if(h.indexOf("via=ai")>=0)return;var i=h.indexOf("#"),b=i<0?h:h.slice(0,i),f=i<0?"":h.slice(i);a.setAttribute("href",b+(b.indexOf("?")<0?"?":"&")+"via=ai"+f);});}catch(e){}})();</script>'
       . '</body></html>';
}

function g_css(): string
{
    return <<<'CSS'
:root{--teal:#0a9a8f;--teal-d:#0a726b;--teal-l:#30bca7;--mint:#64d8c6;--mint-l:#bcecd3;--mint-xl:#e6f7f3;--navy:#12202f;--ink:#24384a;--gray:#5d6b7a;--line:#e3e9ec;--r:16px;--sh:0 2px 8px rgba(18,32,47,.07);--sh2:0 10px 26px rgba(10,154,143,.16)}
*{box-sizing:border-box;min-width:0}
html{-webkit-text-size-adjust:100%}
body{margin:0;font-family:"Noto Sans JP","Hiragino Kaku Gothic ProN","Hiragino Sans",system-ui,-apple-system,sans-serif;
color:var(--navy);background:#fff;line-height:1.85;font-size:15.5px;font-feature-settings:"palt";overflow-x:hidden}
a{color:var(--teal-d);text-decoration-thickness:1px;text-underline-offset:3px}
a:hover{color:var(--teal)}
img{max-width:100%;height:auto}
b,strong{font-weight:700}
.corpbar{background:#f3f6f8;border-bottom:1px solid var(--line);font-size:12px;line-height:1.4}.corpbar .inner{max-width:1080px;margin:0 auto;padding:5px 16px;display:flex;align-items:center;justify-content:space-between;gap:4px 12px;flex-wrap:wrap}.corpbar a{color:#3d4b58;text-decoration:none}.corpbar a:hover{color:#0a726b;text-decoration:underline}.cb-co{display:inline-flex;align-items:center;gap:6px;font-weight:700}.cb-co img{width:20px;height:20px}.cb-links{display:flex;gap:4px 14px;flex-wrap:wrap}@media(min-width:1100px){body:has(.g-cols) .corpbar .inner{max-width:1360px}}
header.site{position:sticky;top:0;z-index:30;background:rgba(255,255,255,.94);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);border-bottom:1px solid var(--line)}
header.site .inner,footer.site .inner{max-width:1080px;margin:0 auto;padding:12px 16px}
header.site .inner{display:flex;gap:10px 18px;align-items:center;flex-wrap:wrap;padding-bottom:0}
.brand{display:flex;align-items:center;gap:10px;text-decoration:none;color:var(--navy);font-weight:900;font-size:17px;line-height:1.25}
.brand .mark{flex:none;width:34px;height:38px;object-fit:contain}
.brand .kg{color:var(--teal-d);font-weight:900}
.brand small{display:block;font-weight:400;font-size:11.5px;color:var(--gray);margin-top:1px}
.q{margin-left:auto;display:flex;gap:6px;flex:1 1 260px;max-width:420px}
.snsbtn{flex:none;margin-left:auto;background:var(--teal);color:#fff;font-weight:900;font-size:13.5px;border-radius:999px;padding:8px 15px;text-decoration:none;white-space:nowrap;box-shadow:var(--sh)}.snsbtn:hover{background:var(--teal-d)}.q+.snsbtn{margin-left:0}
.q input{flex:1;padding:10px 16px;font-size:16px;border:2px solid #cfe5e2;border-radius:999px;background:#fff;font-family:inherit;color:var(--navy)}
.q input:focus{outline:0;border-color:var(--teal)}
.q button{padding:10px 18px;border:0;border-radius:999px;background:var(--teal);color:#fff;font-weight:700;cursor:pointer;font-family:inherit;font-size:15px}
.q button:hover{background:var(--teal-d)}
.gnav{flex:1 0 100%;display:flex;gap:2px;overflow-x:auto;scrollbar-width:none;padding:6px 0 8px}
.gnav::-webkit-scrollbar{display:none}
.gnav a{flex:none;font-size:13.5px;font-weight:700;color:var(--ink);text-decoration:none;padding:5px 13px;border-radius:999px;white-space:nowrap}
.gnav a:hover,.gnav a.on{background:var(--mint-xl);color:var(--teal-d)}
.wrap{max-width:1080px;margin:0 auto;padding:22px 16px 56px;overflow-wrap:anywhere}
.g-cols{display:grid;grid-template-columns:minmax(0,1fr);gap:0}.g-main{min-width:0}
.g-side{min-width:0}.g-side .kpv-cm-box{margin:0 0 14px}
.g-side-box{background:#fff;border:1px solid #e5ebf1;border-radius:14px;padding:12px 14px;margin:0 0 18px}
.g-side-h{font-size:15px;margin:0 0 8px;padding:0;border:0}.g-side-h::before{display:none}.g-side-h small{font-size:11.5px;font-weight:700;color:#0a726b;margin-left:4px}
.g-side-list{list-style:none;margin:0;padding:0;display:grid;gap:6px}
.g-side-list a{display:block;text-decoration:none;color:#12202f;border:1px solid #eef2f5;border-radius:10px;padding:7px 10px}
.g-side-list a:hover{border-color:#0a9a8f;background:#f3faf9}
.g-side-list b{display:block;font-size:13.5px;color:#0a726b}.g-side-list span{display:block;font-size:12px;color:#5d6b7a;line-height:1.5}
.g-side-by{font-size:11.5px;color:#8a97a5;margin:8px 0 0}
@media(max-width:1099px){.g-side{order:2}.g-side .kpv-cm{display:none}.g-side-list{grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr))}}
@media(min-width:1100px){.g-cm-sp{display:none}}
@media(min-width:1100px){main.wrap:has(.g-cols),body:has(.g-cols) header.site .inner,body:has(.g-cols) footer.site .inner{max-width:1360px}.g-cols{grid-template-columns:minmax(0,1fr) 320px;gap:28px;align-items:start}.g-side{order:2}}
h1{font-size:30px;font-weight:900;line-height:1.35;margin:0 0 10px}
h1 small{display:block;font-size:13px;font-weight:400;color:var(--gray);margin-top:4px}
h2{font-size:22px;font-weight:900;line-height:1.4;margin:52px 0 16px;padding:0;border:0}
h2[data-en]::before{content:attr(data-en);display:block;font-size:11.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--teal);margin-bottom:2px}
h2::after{content:"";display:block;width:40px;height:4px;border-radius:2px;background:linear-gradient(90deg,var(--teal),var(--mint));margin-top:8px}
h2+.note,h2+p.note{margin-top:-4px}
h3{font-size:17px;font-weight:700;line-height:1.5}
.lead{color:var(--ink);font-size:15.5px;margin:0 0 20px;line-height:1.9}
.crumb{font-size:12.5px;color:var(--gray);margin:0 0 14px}
.crumb a{color:var(--gray)}
.hero{position:relative;overflow:hidden;border-radius:28px;padding:44px 36px 36px;margin:2px 0 18px;
background:linear-gradient(135deg,#eaf9f5 0%,#c9f0e5 48%,#8fe3d3 100%);isolation:isolate}
.hero::before,.hero::after{content:"";position:absolute;border-radius:50%;z-index:-1}
.hero::before{width:460px;height:460px;right:-140px;top:-190px;background:rgba(255,255,255,.38)}
.hero::after{width:300px;height:300px;left:-110px;bottom:-170px;background:rgba(10,154,143,.10)}
.hero .kick,.kick{font-size:11.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--teal-d);margin:0 0 10px}
.hero h1{font-size:38px;line-height:1.3;margin:0 0 14px;letter-spacing:.01em}
.hero .lead{max-width:720px;margin-bottom:22px}
.hero .crumb{margin-bottom:8px}
.hero .q{margin:0;max-width:560px;flex:none;width:100%}
.hero .q input{border-color:#fff;box-shadow:var(--sh);padding:13px 20px;font-size:16.5px}
.hero .q button{padding:13px 24px;font-size:16px;box-shadow:var(--sh)}
.hero.p{padding:32px 30px 28px;border-radius:24px;background:linear-gradient(135deg,#f2fbf8 0%,#dcf4ec 55%,#bfeee2 100%)}
.hero.p h1{font-size:32px}
.hero .pill{background:#fff;color:var(--teal-d)}
.hero .pill.gray{background:rgba(255,255,255,.7);color:var(--ink)}
.hero .note{color:var(--ink)}
.facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(150px,100%),1fr));gap:12px 18px;margin:28px 0 0}
.facts .f b{display:block;font-size:40px;font-weight:900;line-height:1;letter-spacing:-.01em;color:var(--navy);font-feature-settings:"tnum"}
.facts .f b i{font-style:normal;font-size:15px;font-weight:700;margin-left:3px;color:var(--teal-d)}
.facts .f span{display:block;font-size:12.5px;color:var(--ink);margin-top:7px;font-weight:700}
.kv{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(150px,100%),1fr));gap:12px;margin:18px 0}
.kv .c{background:var(--mint-xl);border:0;border-radius:var(--r);padding:18px 16px 16px;text-align:left}
.hero .kv{margin:24px 0 0}
.hero .kv .c{background:rgba(255,255,255,.72)}
.kv .c b{display:block;font-size:36px;font-weight:900;line-height:1;color:var(--navy);font-feature-settings:"tnum"}
.kv .c span{display:block;font-size:12.5px;color:var(--ink);margin-top:8px;font-weight:700;line-height:1.5}
.btn{display:inline-flex;align-items:center;gap:8px;padding:11px 22px;border-radius:999px;background:var(--teal);color:#fff;font-weight:700;text-decoration:none;font-size:15px;box-shadow:var(--sh);border:2px solid var(--teal);line-height:1.4}
.btn:hover{background:var(--teal-d);border-color:var(--teal-d);color:#fff}
.btn::after{content:"›";font-size:19px;line-height:1;margin-top:-2px}
.btn.o{background:#fff;color:var(--navy);border-color:var(--navy);box-shadow:none}
.btn.o:hover{background:var(--mint-xl);color:var(--navy)}
.btn.s{padding:8px 16px;font-size:13.5px}
.more{margin:16px 0 0}
.panel{background:#fff;border:1px solid var(--line);border-radius:var(--r);padding:20px 22px;margin-bottom:16px;box-shadow:var(--sh)}
.panel>:first-child{margin-top:0}
.panel>:last-child{margin-bottom:0}
.panel.note{background:var(--mint-xl);border:0;box-shadow:none;color:var(--ink);font-size:14px;line-height:1.85}
.panel.insight{border-left:5px solid var(--teal)}
.panel.uniq{border-left:5px solid #2b4a8b}
.panel.hl{border-left:5px solid #b3621e}
.panel.stat{border-left:5px solid #4a6fa5}
blockquote.kaigi{margin:8px 0;padding:10px 14px;background:#f6fbf9;border-left:3px solid var(--mint);font-size:.93rem;line-height:1.85;border-radius:0 8px 8px 0}
.panel.insight p{line-height:1.9;margin:0 0 10px}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(240px,100%),1fr));gap:14px}
.card{display:block;position:relative;background:#fff;border:1px solid var(--line);border-radius:var(--r);padding:18px 34px 16px 18px;
text-decoration:none;color:inherit;box-shadow:var(--sh);transition:transform .15s,box-shadow .15s,border-color .15s}
.card::after{content:"›";position:absolute;right:14px;top:50%;transform:translateY(-50%);font-size:22px;font-weight:900;color:#a9dfd6;line-height:1}
.card:hover{transform:translateY(-2px);box-shadow:var(--sh2);border-color:var(--mint);color:inherit}
.card:hover::after{color:var(--teal)}
.card .nm{font-weight:900;font-size:16.5px;line-height:1.45}
.card .mt{font-size:12.5px;color:var(--gray);margin-top:4px}
.card .n{font-size:13.5px;color:var(--teal-d);font-weight:700;margin-top:8px;line-height:1.6}
.pill{display:inline-block;font-size:11.5px;font-weight:700;border-radius:999px;padding:3px 10px;
background:var(--mint-xl);color:var(--teal-d);border:0;white-space:nowrap;line-height:1.6}
.pill.gray{background:#eef2f4;color:var(--gray)}
a.pill{padding:6px 14px;font-size:13px;text-decoration:none}
a.pill:hover{background:var(--mint-l);color:var(--navy)}
.sp{background:#fff;border:1px solid var(--line);border-radius:var(--r);padding:16px 18px;margin-bottom:12px;box-shadow:var(--sh)}
.sp .m{font-size:12.5px;color:var(--gray);display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.sp .m b{color:var(--teal-d);font-size:13.5px}
.sp .m .pill,.nw .m .pill,.xp .m .pill{white-space:normal;max-width:100%}
.sp .t{margin:8px 0 0;line-height:1.9}
.sp mark{background:#fff3b0;padding:0 1px}
.sp .lk{font-size:12.5px;margin-top:10px}
.nw{background:#fff;border:1px solid var(--line);border-left:4px solid var(--teal);border-radius:12px;padding:11px 14px;margin-bottom:8px}
.nw .m{font-size:12.5px;color:var(--gray);display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.nw .m b{color:var(--teal-d)}
.nw .t{margin:5px 0 0;font-size:14.5px;line-height:1.65}
.nw .lk{font-size:12.5px;color:var(--gray);margin-top:6px}
.top3{display:flex;gap:8px;flex-wrap:wrap;margin:10px 0 0;align-items:center}
.top3 a{font-size:13px;background:var(--mint-xl);border:0;border-radius:999px;padding:5px 13px;text-decoration:none;font-weight:700}
.top3 a:hover{background:var(--mint-l);color:var(--navy)}
.offl{display:flex;gap:8px;flex-wrap:wrap;margin:10px 0 8px}
.offl a{display:inline-flex;align-items:center;gap:6px;font-size:13.5px;background:#fff;border:1.5px solid #cfe5e2;
border-radius:999px;padding:7px 15px;text-decoration:none;color:var(--navy);font-weight:700}
.offl a:hover{border-color:var(--teal);background:var(--mint-xl)}
.offl a b{color:var(--teal-d);font-size:14px}
.vgrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(260px,100%),1fr));gap:14px}
.vcard{background:#fff;border:1px solid var(--line);border-radius:var(--r);overflow:hidden;box-shadow:var(--sh)}
.vcard iframe{width:100%;aspect-ratio:16/9;border:0;display:block}
.vthumb{display:block;width:100%;padding:0;border:0;background:#000;cursor:pointer;position:relative;line-height:0}
.vthumb img{width:100%;height:auto;aspect-ratio:16/9;object-fit:cover;display:block;opacity:.92}
.vthumb:hover img{opacity:1}
.vplay{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;
font-size:34px;color:#fff;text-shadow:0 2px 10px rgba(0,0,0,.6)}
.vmeta{padding:10px 12px;font-size:13.5px;line-height:1.6}
.vmeta a{display:block;margin-top:2px}
.xp{background:#fff;border:1px solid var(--line);border-radius:var(--r);padding:14px 16px;margin-bottom:10px;box-shadow:var(--sh)}
.xp .m{font-size:12.5px;color:var(--gray);display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.xp .t{margin:6px 0 0;font-size:14.5px;line-height:1.8;white-space:pre-wrap}
.xp .lk{font-size:12.5px;margin-top:8px}
.maker{border-top:1px solid var(--line);margin-top:18px;padding-top:18px}
.mk-logo{display:inline-flex;align-items:center;gap:10px;text-decoration:none;color:var(--navy)}
.mk-logo img{border-radius:10px}
.mk-logo b{font-size:14px}
.mk-logo small{display:block;font-size:12px;color:var(--gray);font-weight:400}
.mk-links{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
.mk-links a{font-size:13px;background:#fff;border:1.5px solid #cfe5e2;border-radius:999px;
padding:6px 14px;text-decoration:none;color:var(--navy);font-weight:700}
.mk-links a:hover{border-color:var(--teal)}
.mk-links a:first-child{background:var(--teal);border-color:var(--teal);color:#fff}
table{width:100%;border-collapse:separate;border-spacing:0;font-size:14px;background:#fff;border:1px solid var(--line);border-radius:12px;overflow:hidden}
th,td{border:0;border-bottom:1px solid var(--line);padding:9px 12px;text-align:left;vertical-align:top}
tr:last-child td{border-bottom:0}
th{background:#f3faf8;white-space:nowrap;font-weight:700;color:var(--ink)}
td.n,th.n{text-align:right;white-space:nowrap;font-feature-settings:"tnum"}
.bar{height:8px;background:var(--mint-xl);border-radius:4px;overflow:hidden;min-width:60px}
.bar i{display:block;height:100%;background:linear-gradient(90deg,var(--teal),var(--mint));border-radius:4px}
.pager{display:flex;gap:8px;flex-wrap:wrap;margin-top:20px}
.pager a,.pager span{padding:8px 14px;border:1.5px solid #cfe5e2;border-radius:999px;background:#fff;text-decoration:none;font-size:14px;font-weight:700;color:var(--navy)}
.pager a:hover{border-color:var(--teal)}
.pager .now{background:var(--teal);color:#fff;border-color:var(--teal)}
.note{font-size:13px;color:var(--gray)}
footer.site{background:linear-gradient(180deg,#fff 0%,#eef8f5 100%);border-top:1px solid var(--line);margin-top:56px}
footer.site .inner{padding:36px 16px 40px}
footer.site p{font-size:12.5px;color:var(--gray);margin:0 0 8px}
.scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}
.scroll table{min-width:520px}
/* 統計は「ラベル｜値」の2列しかない。520pxを強いると、スマホで値が画面の外に出て
   ラベルだけ見える状態になる（数字を見せる表なのに数字が見えない）。ここだけ外す。 */
.stat .scroll table{min-width:0}
/* 制度の説明（explain）。ラベルを見出しに、説明をぶら下げる。 */
.explain{margin:0}
.explain dt{font-weight:700;color:var(--ink);margin:0 0 .25em}
.explain dd{margin:0 0 1em;padding:0 0 0 .9em;border-left:3px solid var(--mint-xl)}
.explain dd:last-child{margin-bottom:0}
.stat .scroll table td:first-child{width:auto}
/* **数字だけ**を折り返さない。セル全体に nowrap を掛けると、
   ぶら下がる注記が枠を越え、さらに値側が幅を取ってラベルが「愛知/県」と割れる。 */
.stat .scroll table td.n{white-space:normal}
.stat .scroll table td.n b{white-space:nowrap}
.stat .scroll table td.n .note{display:block}
/* **列幅を中身に決めさせない。** 自動だと、注記の長い値側が幅を取り、
   「愛知県」が『愛知/県』と割れる。keep-all で短い語は割らず、
   収まらない長いラベルだけ break-word で折る（anywhere は keep-all を打ち消す）。 */
.stat .scroll table{table-layout:fixed}
.stat .scroll table td:first-child{width:42%;word-break:keep-all;overflow-wrap:break-word}
@media(max-width:640px){
header.site .inner{padding:10px 16px 0}
.brand{font-size:15px}.brand small{display:none}.brand .mark{width:30px;height:34px}
.q{flex:1 1 100%;max-width:none;margin-left:0;order:2}
.snsbtn{order:1;margin-left:auto!important;padding:6px 12px;font-size:12.5px}
.gnav{order:3}
.wrap{padding-top:16px}
h1{font-size:24px}h2{font-size:19.5px;margin-top:40px}
.hero{padding:28px 20px 26px;border-radius:20px}.hero h1{font-size:27px}.hero.p{padding:22px 18px 22px}.hero.p h1{font-size:25px}
.hero::before{width:300px;height:300px;right:-120px;top:-150px}
.facts{gap:14px 12px;margin-top:22px}.facts .f b{font-size:31px}.kv .c b{font-size:29px}
.panel{padding:16px}.card{padding:15px 30px 14px 15px}
}
CSS;
}

/** 議員の小さなカード */
function g_card(array $g): string
{
    return '<a class="card" href="' . g_url($g['slug']) . '">'
        . '<div class="nm">' . g_e($g['plain']) . '</div>'
        . '<div class="mt">' . g_e($g['house']) . ' ' . g_e(g_ku($g['district'])) . '</div>'
        . '<div class="mt"><span class="pill">' . g_e($g['party']) . '</span></div>'
        . '<div class="n">質問・討論の発言 ' . number_format((int)$g['n_q']) . '回</div></a>';
}

/** 選挙区の表記を整える（（比）東海 → 比例東海） */
function g_ku(string $d): string
{
    if (strpos($d, '東海') !== false) { return '比例東海'; }
    return preg_match('/^愛知(\d+)$/u', $d, $m) ? '愛知' . $m[1] . '区' : $d;
}

/** 動きを1件出す。**見出しと日付と発表元とリンクだけ。** */
function g_news_item(array $n, bool $compact = false): string
{
    $badge = $n['source'] === 'gian' ? '議案' : g_e($n['publisher']);
    $cls = $n['source'] === 'gian' ? 'pill' : 'pill gray';
    $h = '<div class="nw"><div class="m">'
       . '<b>' . g_e(g_date($n['date'])) . '</b>'
       . '<span class="' . $cls . '">' . $badge . '</span>'
       . ($n['source'] === 'gian' && $n['kind'] ? '<span class="note">' . g_e($n['kind']) . '</span>' : '')
       . '</div>'
       . '<p class="t">' . ($n['url']
            ? '<a href="' . g_e($n['url']) . '" rel="nofollow noopener" target="_blank">'
              . g_e($n['title']) . '</a>'
            : g_e($n['title'])) . '</p>';
    if (!$compact && $n['source'] === 'gian' && $n['submitter']) {
        $h .= '<div class="lk">提出 ' . g_e($n['submitter']);
        if ($n['giin_id']) {
            $g = g_one('SELECT plain,slug FROM giin WHERE id=?', [(int)$n['giin_id']]);
            if ($g) { $h .= '　<a href="' . g_url($g['slug']) . '">' . g_e($g['plain']) . 'のページ</a>'; }
        }
        $h .= '</div>';
    }
    return $h . '</div>';
}

/** 公式リンクの並び。どこで確認したかも一緒に出す。 */
function g_official(array $L): string
{
    if (!$L) { return ''; }
    $items = [
        'site'      => ['公式サイト', '🔗'],
        'x'         => ['X', '𝕏'],
        'youtube'   => ['YouTube', '▶'],
        'instagram' => ['Instagram', '◎'],
        'facebook'  => ['Facebook', 'f'],
        'line'      => ['LINE', 'L'],
        'tiktok'    => ['TikTok', '♪'],
        'note'      => ['note', 'n'],
        'blog'      => ['ブログ', '✎'],
    ];
    $h = '<div class="offl">';
    foreach ($items as $k => [$label, $icon]) {
        if (empty($L[$k])) { continue; }
        $h .= '<a href="' . g_e($L[$k]) . '" rel="nofollow noopener" target="_blank">'
            . '<b>' . $icon . '</b>' . g_e($label) . '</a>';
    }
    $h .= '</div>';
    if (!empty($L['source'])) {
        $slabel = !empty($L['source_label']) ? $L['source_label'] : '本人の公式サイト';
        $h .= '<p class="note">これらは <a href="' . g_e($L['source']) . '" rel="nofollow noopener" '
            . 'target="_blank">' . g_e($slabel) . '</a>に掲載されているリンクです'
            . (!empty($L['checked_at']) ? '（' . g_e($L['checked_at']) . ' 確認）' : '') . '。'
            . '検索結果から拾ったものは載せていません。</p>';
    }
    return $h;
}

/** YouTube新着。**サムネを押すまで YouTube は読み込まない**（勝手に通信させない）。
 *  再生は youtube-nocookie.com の公式埋め込みに任せる。 */
function g_video_grid(array $vs): string
{
    if (!$vs) { return ''; }
    $h = '<div class="vgrid">';
    foreach ($vs as $v) {
        $h .= '<div class="vcard" data-vid="' . g_e($v['video_id']) . '">'
            . '<button class="vthumb" type="button" aria-label="再生: ' . g_e($v['title']) . '">'
            . '<img src="' . g_e($v['thumb']) . '" alt="" loading="lazy" width="480" height="360">'
            . '<span class="vplay">▶</span></button>'
            . '<div class="vmeta"><span class="note">' . g_e(g_date($v['published'])) . '</span>'
            . '<a href="https://www.youtube.com/watch?v=' . g_e($v['video_id'])
            . '" rel="nofollow noopener" target="_blank">' . g_e($v['title']) . '</a></div></div>';
    }
    return $h . '</div>'
        . '<script>document.querySelectorAll(".vcard .vthumb").forEach(function(b){'
        . 'b.addEventListener("click",function(){var c=b.closest(".vcard"),i=document.createElement("iframe");'
        . 'i.src="https://www.youtube-nocookie.com/embed/"+c.dataset.vid+"?autoplay=1&rel=0";'
        . 'i.title="YouTube";i.allow="accelerometer;autoplay;clipboard-write;encrypted-media;picture-in-picture";'
        . 'i.allowFullscreen=true;i.loading="lazy";b.replaceWith(i)})});</script>';
}

/** Xの投稿1件。**抜粋とXへのリンクだけ。本文の全文はXで読んでもらう。** */
function g_xpost(array $p): string
{
    $u = 'https://x.com/' . rawurlencode($p['screen_name']) . '/status/' . rawurlencode($p['post_id']);
    $t = g_excerpt($p['body'], 220);
    return '<div class="xp"><div class="m"><b>' . g_e($p['posted']) . '</b>'
        . '<span class="pill gray">@' . g_e($p['screen_name']) . '</span>'
        . ((int)$p['is_repost'] ? '<span class="pill gray">リポスト</span>' : '')
        . '</div>'
        . '<p class="t">' . g_e($t) . '</p>'
        . '<div class="lk"><a href="' . g_e($u) . '" rel="nofollow noopener" target="_blank">'
        . 'Xで読む</a></div></div>';
}


/**
 * AIシステム基盤の資料（右の欄・動画の下。2026-12-03 ユーザー指示「トラッカーの右側のPRのエリアの動画の下に、このPDFのエリアを縦型になるけど、うまく配置して」）。
 * kappstore・vibeblog・exbridge.jp トップと同じ3つのボタン（資料・AI-IT顧問契約・2日で作る）。欄が320pxなので縦に積む。価格は書かない。
 */
function g_side_kiban(string $ref): string
{
    $r = g_e($ref);
    $btn = 'display:block;text-align:center;padding:8px 10px;border-radius:10px;font-weight:700;font-size:13.5px;text-decoration:none;';
    return '<section class="g-side-box" style="border:2px solid #0a8f85;background:#f2fbf9">'
         . '<p style="margin:0 0 2px;font-size:11.5px;font-weight:800;letter-spacing:.08em;color:#0a8f85">PR・ご提案</p>'
         . '<h2 class="g-side-h" style="line-height:1.45">AIシステム基盤を、AI-IT顧問契約で作りませんか</h2>'
         . '<div style="display:flex;gap:10px;align-items:flex-start;margin:0 0 10px">'
         . '<a href="https://exbridge.jp/pdf/ai-system-kiban.pdf#ref=' . $r . '-kiban" download="ai-system-kiban.pdf" style="flex:0 0 92px;display:block;border:1px solid #d5dee8;border-radius:6px;overflow:hidden;background:#fff">'
         . '<img src="https://exbridge.jp/pdf/ai-system-kiban.png" width="992" height="1404" loading="lazy" alt="AIシステム基盤の説明資料（A4・1枚）" style="display:block;width:100%;height:auto"></a>'
         . '<p style="margin:0;font-size:12.5px;line-height:1.7;color:#33424f">Copilot・ChatGPT を入れただけでは、業務は自動化されません。AIが受注・メール・会計などの業務システムを直接操作できる土台を、御社の業務に合わせて作ります。</p></div>'
         . '<div style="display:grid;gap:6px">'
         . '<a href="https://exbridge.jp/pdf/ai-system-kiban.pdf#ref=' . $r . '-kiban" download="ai-system-kiban.pdf" style="' . $btn . 'background:#0a8f85;color:#fff">資料をダウンロード（PDF・A4・1枚）</a>'
         . '<a href="https://exbridge.jp/ai-it-komon.html#ref=' . $r . '-kiban" style="' . $btn . 'border:2px solid #0a8f85;color:#0a8f85;background:#fff;padding:6px 10px">AI-IT顧問契約を見る</a>'
         . '<a href="https://kappstore.exbridge.jp/ai-2days#ref=' . $r . '-kiban-2days" style="' . $btn . 'border:2px solid #0a8f85;color:#0a8f85;background:#fff;padding:6px 10px">AI業務システムを2日で作る</a>'
         . '</div></section>';
}

/**
 * 右の列（Yahoo の右上の動画枠のイメージ）。上に当社システムのPVを流すCM枠（kurage_web/kpv_cm.js）、
 * その下に災害系のデモへのリンク。広い画面では本文の右に、スマホでは本文の前（見出しのすぐ下）に出る。
 * 当社の公開先（xb4g.com）でだけ出す。配布版を置いたサイトからは当社へ通信しない。
 * 使い方: echo g_side_open('giin-top'); … 本文 … echo g_side_close();
 */
function g_side_open(string $ref): string
{
    if (($_SERVER['HTTP_HOST'] ?? '') !== 'xb4g.com') { return '<div class="g-main">'; }
    $demos = [
        ['kbousai', '防災AIチャット', '住所か現在地で、警報・避難・川と台風をまとめて'],
        ['kflood', '洪水・内水ハザードマップ', '住所で何メートル何日浸かるか'],
        ['khazard', '土砂災害ハザードマップ', '住所が警戒区域の中か'],
        ['ktsunami', '津波浸水想定マップ', '住所で津波の浸水の深さ'],
        ['krefuge', '避難所マップ', '住所から避難所まで徒歩何分'],
        ['kriskarea', '災害危険区域マップ', '建築基準法39条の区域か'],
        ['kmorido', '盛土規制区域マップ', '住所が盛土の規制区域か'],
        ['kjishin', '地震ハザードマップ（名古屋）', '揺れやすさと被害の想定'],
        ['khisai', '被災者支援ナビ', '被災後に使える支援制度を状況から'],
    ];
    $li = '';
    foreach ($demos as $d) {
        $li .= '<li><a href="https://kurage.exbridge.jp/' . $d[0] . '.php/?ref=' . g_e($ref) . '-side-' . $d[0] . '">'
             . '<b>' . g_e($d[1]) . '</b><span>' . g_e($d[2]) . '</span></a></li>';
    }
    // 姉妹システムのバナー（2026-10-23 ユーザー指示）。並びと説明は kpayload/scripts/sister-side.ts と揃える
    $sis = [
        ['academic', 'Kurage 論文トラッカー', '東海・関東の大学の研究と、国会の議論をつなぐ', 'https://exbridge.jp/academic/', 'https://exbridge.jp/images/academic/index.png'],
        ['shocho', 'Kurage 省庁トラッカー', '各府省の新しい発表と、国会の議論を並べる', 'https://exbridge.jp/shocho/', 'https://exbridge.jp/images/shocho/index.png'],
        ['kshuisho', 'Kurage 質問主意書アシスト', '1947年からの質問主意書と答弁書を本文まで検索', 'https://kurage.exbridge.jp/kshuisho.php/', 'https://kurage.exbridge.jp/images/ogp/kshuisho.png'],
    ];
    $sb = '';
    foreach ($sis as $x) {
        $sb .= '<a href="' . g_e($x[3]) . '#ref=' . g_e($ref) . '-side-' . $x[0] . '" style="display:block;text-decoration:none;color:#12202f;border:1px solid #eef2f5;border-radius:12px;overflow:hidden;background:#fff">'
             . '<img src="' . g_e($x[4]) . '" width="1200" height="630" loading="lazy" alt="' . g_e($x[1]) . '" style="display:block;width:100%;height:auto;aspect-ratio:1200/630;object-fit:cover;background:#f3faf9">'
             . '<b style="display:block;font-size:13.5px;color:#0a726b;padding:8px 10px 0">' . g_e($x[1]) . '</b>'
             . '<span style="display:block;font-size:12px;color:#5d6b7a;line-height:1.5;padding:2px 10px 9px">' . g_e($x[2]) . '</span></a>';
    }
    return '<div class="g-cols"><aside class="g-side" aria-label="当社のシステム">'
         . '<div class="kpv-cm" data-ref="' . g_e($ref) . '"></div>'
         . g_side_kiban($ref)
         . '<section class="g-side-box"><h2 class="g-side-h">国会・研究・省庁をつなぐ <small>Kurage</small></h2>'
         . '<div style="display:grid;gap:10px;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr))">' . $sb . '</div></section>'
         . '<section class="g-side-box"><h2 class="g-side-h">災害に備えるシステム</h2><ul class="g-side-list">' . $li . '</ul>'
         . '<p class="g-side-by">株式会社エクスブリッジ（名古屋）</p></section>'
         . '</aside><div class="g-main">';
}

/** スマホ用のCM枠（広い画面では出さない。右の列のCM枠と二重にしない）。 */
function g_cm_sp(string $ref): string
{
    if (($_SERVER['HTTP_HOST'] ?? '') !== 'xb4g.com') { return ''; }
    return '<div class="kpv-cm g-cm-sp" data-ref="' . g_e($ref) . '-sp"></div>';
}

function g_side_close(): string
{
    return (($_SERVER['HTTP_HOST'] ?? '') !== 'xb4g.com') ? '</div>' : '</div></div>';
}

/** ページ送り。 */
function g_pager(int $page, int $total, int $per, string $base): void
{
    $last = (int)ceil($total / $per);
    if ($last <= 1) { return; }
    $sep = strpos($base, '?') === false ? '?' : '&';
    echo '<div class="pager">';
    if ($page > 1) { echo '<a href="' . g_e($base . $sep . 'p=' . ($page - 1)) . '">前へ</a>'; }
    $from = max(1, $page - 2); $to = min($last, $page + 2);
    if ($from > 1) { echo '<a href="' . g_e($base . $sep . 'p=1') . '">1</a><span>…</span>'; }
    for ($i = $from; $i <= $to; $i++) {
        echo $i === $page ? '<span class="now">' . $i . '</span>'
                          : '<a href="' . g_e($base . $sep . 'p=' . $i) . '">' . $i . '</a>';
    }
    if ($to < $last) { echo '<span>…</span><a href="' . g_e($base . $sep . 'p=' . $last) . '">' . $last . '</a>'; }
    if ($page < $last) { echo '<a href="' . g_e($base . $sep . 'p=' . ($page + 1)) . '">次へ</a>'; }
    echo '</div>';
}

/** 国会トラッカー単体（Kurage 国会トラッカー）のフッター。名簿を持たないので、議員発言ログの断り書きは出さない */
function g_foot_tracker(): void
{
    $own = ($_SERVER['HTTP_HOST'] ?? '') === 'xb4g.com';
    echo '</main>' . g_company_pr('kokkai-tracker') . '<footer class="site"><div class="inner">'
       . '<p><b>出典</b>：国立国会図書館 国会会議録検索システム（発言本文・会議名・日付）。本文の全文は各会議録でご確認ください。</p>'
       . '<p><b>このサイトについて</b>：テーマの語を含む発言を会議録から機械的に集め、抜粋と会議録へのリンクを並べています。'
       . '要約・論評・賛否の判定は行いません。特定の政党・候補者を支援する目的のサイトではありません。'
       . '　<a href="' . g_url('about') . '">このサイトについて</a></p>'
       . ($own ? '<p class="note">作っている会社：<a href="https://exbridge.jp/#ref=kokkai-tracker">株式会社エクスブリッジ</a>（名古屋のAIシステム開発会社）</p>' : '')
       . g_exb_about('exb-about-kokkai-tracker')
       . '</div></footer>'
       . '<script>(function(){var h=location.hash.slice(1),i=h.split("&")[0];if(i&&i.indexOf("ref=")!==0&&h.indexOf("ref=")>0){var e=document.getElementById(i);if(e){e.scrollIntoView();}}})();</script>'
       . '</body></html>';
}
