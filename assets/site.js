/* ============================================================
   元町休憩室 SELF CAFE — 共通スクリプト
   ============================================================ */

/* ★★★ ① 公式LINEのURLをここに入れてください ★★★
   例: const LINE_URL = "https://lin.ee/xxxxxxx";
   空のままだと、LINEボタンは「準備中」の案内を表示します。 */
const LINE_URL = "https://lin.ee/UnFVxeE";

/* ★★★ ② 申込みフォームの送信先 ★★★
   - サーバー（PHPが動く環境）なら "send.php" のままでOK
   - 外部サービス（Formspree等）を使う場合はそのURLを入れる
   - 空にすると、メールソフトが立ち上がる方式（mailto）に自動で切り替わります */
const FORM_ENDPOINT = "send.php";

/* 申込みの通知先メールアドレス（mailto方式のときに使用） */
const CONTACT_MAIL = "info@kyuukeizyo.com";

(function () {
  /* --- LINEボタンのリンクを一括設定 --- */
  document.querySelectorAll('.js-line').forEach(function (a) {
    if (LINE_URL) {
      a.href = LINE_URL;
    } else {
      a.href = '#';
      a.removeAttribute('target');
      a.addEventListener('click', function (e) {
        e.preventDefault();
        alert('公式LINEは現在準備中です。開設までいましばらくお待ちください。\n\nお申込みは「メンバーシップお申込みフォーム」からも承っております。');
      });
    }
  });

  /* --- ヘッダーの影 --- */
  var nav = document.getElementById('nav');
  if (nav) {
    var onScroll = function () { nav.classList.toggle('scrolled', window.scrollY > 10); };
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
  }

  /* --- スクロール出現アニメーション --- */
  var items = document.querySelectorAll('.rv');
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en, i) {
        if (en.isIntersecting) {
          en.target.style.transitionDelay = (Math.min(i, 5) * 60) + 'ms';
          en.target.classList.add('on');
          io.unobserve(en.target);
        }
      });
    }, { threshold: .12, rootMargin: '0px 0px -40px 0px' });
    items.forEach(function (el) { io.observe(el); });
  } else {
    items.forEach(function (el) { el.classList.add('on'); });
  }
})();
