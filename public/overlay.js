/* ตัวช่วยร่วมของหน้า overlay: ย่อขยายให้พอดี OBS, ธีมสี, ดึงข้อมูล, อัปเดตสดผ่าน SSE */
(function () {
  var stage = document.getElementById('stage');
  function fit() {
    var s = Math.min(innerWidth / 1920, innerHeight / 1080);
    stage.style.transform = 'translate(-50%,-50%) scale(' + s + ')';
  }
  addEventListener('resize', fit);
  fit();
  if (/[?&]bg=0/.test(location.search)) document.body.classList.add('nobg');

  function rgb(h) { return [parseInt(h.slice(1, 3), 16), parseInt(h.slice(3, 5), 16), parseInt(h.slice(5, 7), 16)]; }
  function hex(a) { return '#' + a.map(function (v) { return ('0' + v.toString(16)).slice(-2); }).join(''); }
  var lastKey = '';
  var GFONTS = { 'Kanit': '400;600;700;800', 'Prompt': '400;600;700;800', 'Sarabun': '400;600;700;800', 'Noto Sans Thai': '400;600;700;800', 'Mitr': '400;500;600;700', 'Anuphan': '400;600;700', 'Bai Jamjuree': '400;600;700', 'Chakra Petch': '400;600;700', 'K2D': '400;600;700;800', 'IBM Plex Sans Thai': '400;600;700', 'Athiti': '400;600;700', 'Krub': '400;600;700', 'Pridi': '400;600;700' };

  function fontOf(name, custom) { return name === 'custom' ? (custom || 'Kanit') : (name || 'Kanit'); }
  function loadFont(id, name, fonts) {
    var w = GFONTS[name], lk = document.getElementById(id);
    var c = (fonts || []).filter(function (f) { return f.name === name; })[0];
    if (c) w = c.url ? null : '400;700';   // ฟอนต์ที่อัปโหลดไม่ต้องโหลดจาก Google; ฟอนต์ Google ที่เพิ่มเองใช้ 400/700
    if (w && name !== 'Kanit') {
      var base = 'https://fonts.googleapis.com/css2?family=' + name.replace(/ /g, '+');
      var href = base + ':wght@' + w + '&display=swap';
      if (!lk) { lk = document.createElement('link'); lk.id = id; lk.rel = 'stylesheet'; document.head.appendChild(lk); }
      if (lk.getAttribute('href') !== href) {
        lk.onerror = function () { lk.onerror = null; lk.setAttribute('href', base + '&display=swap'); };   // ฟอนต์ที่ไม่มีน้ำหนักนั้น
        lk.setAttribute('href', href);
      }
    } else if (lk) lk.remove();
  }

  window.Ov = {
    // ย่อฟอนต์ลงทีละ 1px จนข้อความพอดีช่อง (ใช้กับชื่อทีมยาวๆ)
    fit: function (el, max, min) {
      var sz = max; el.style.fontSize = sz + 'px';
      while (el.scrollWidth > el.clientWidth && sz > min) { sz -= 1; el.style.fontSize = sz + 'px'; }
    },
    applyTheme: function (th, fonts) {
      if (!th) return;
      var key = JSON.stringify([th, fonts]);
      if (key === lastKey) return;
      lastKey = key;
      var acc = th.accent || '#ff3b4e';
      var a = rgb(acc), st = document.documentElement.style;
      var dark = a.map(function (v) { return Math.round(v * 0.78); });
      var light = a.map(function (v) { return Math.round(v + (255 - v) * 0.4); });
      var p1 = a.map(function (v) { return Math.round(v * 0.3); });
      var p2 = a.map(function (v) { return Math.round(v * 0.09) + 6; });
      st.setProperty('--acc', acc);
      st.setProperty('--acc-rgb', a.join(','));
      st.setProperty('--acc2', hex(dark));
      st.setProperty('--acc2-rgb', dark.join(','));
      st.setProperty('--acc-l', hex(light));
      st.setProperty('--pan1-rgb', p1.join(','));
      st.setProperty('--pan2-rgb', p2.join(','));
      // พื้นหลัง: ถ้าไม่กำหนดสีเอง ใช้สีอัตโนมัติจากสีธีม
      var base = th.bg ? rgb(th.bg) : p2;
      var base2 = th.bg ? base.map(function (v) { return Math.round(v * 0.7); }) : [10, 6, 16];
      st.setProperty('--bg-a', hex(base));
      st.setProperty('--bg-b', hex(base2));
      st.setProperty('--glow', th.glow === false ? 0 : 1);
      var main = fontOf(th.font, th.fontCustom);
      var head = th.fontHead && th.fontHead !== 'same' ? fontOf(th.fontHead, th.fontHeadCustom) : main;
      st.setProperty('--font', "'" + main.replace(/'/g, '') + "'");
      st.setProperty('--font-head', "'" + head.replace(/'/g, '') + "'");
      var css = '';
      (fonts || []).forEach(function (f) {
        if (!f.url) return;
        var fmt = { ttf: 'truetype', otf: 'opentype', woff: 'woff', woff2: 'woff2' }[f.url.split('.').pop()];
        css += "@font-face{font-family:'" + f.name + "';src:url('" + f.url + "')" + (fmt ? " format('" + fmt + "')" : '') + ";font-weight:100 900;font-display:swap}";
      });
      var stl = document.getElementById('cfonts');
      if (!stl) { stl = document.createElement('style'); stl.id = 'cfonts'; document.head.appendChild(stl); }
      if (stl.textContent !== css) stl.textContent = css;
      loadFont('gfont', th.font, fonts);
      loadFont('gfont2', th.fontHead && th.fontHead !== 'same' ? th.fontHead : '', fonts);
      document.body.classList.toggle('nobg', th.transparent === true || /[?&]bg=0/.test(location.search));
    },
    initials: function (n) {
      return String(n || '').replace(/\s+/g, '').slice(0, 2).toUpperCase();
    },
    setLogo: function (el, logo, name) {
      if (logo) {
        if (el.dataset.src !== logo) {
          el.dataset.src = logo;
          el.textContent = '';
          var im = new Image();
          im.src = logo;
          im.alt = '';
          el.appendChild(im);
        }
      } else {
        el.dataset.src = '';
        el.textContent = window.Ov.initials(name);
      }
    },
    setColor: function (el, color) {
      if (color) el.style.setProperty('--tc', color); else el.style.removeProperty('--tc');
    },
    start: function (render) {
      var saved = document.getElementById('saved-overlay');
      if (saved) {
        var data = JSON.parse(saved.textContent);
        window.Ov.applyTheme(data.state.theme, data.state.customFonts);
        render(data);
        return;
      }
      var pending = false;
      function pull() {
        if (pending) return;
        pending = true;
        fetch('/api/state', { cache: 'no-store' })
          .then(function (r) { return r.json(); })
          .then(function (d) { window.Ov.applyTheme(d.state.theme, d.state.customFonts); render(d); })
          .catch(function () {})
          .finally(function () { pending = false; });
      }
      pull();
      setInterval(pull, 2000);
    }
  };
})();
