(function () {
  'use strict';

  /* ---------- LRC 下载按钮 ---------- */
  function bindDownload(block) {
    var button = block.querySelector('.gf-lrc-download');
    var dataEl = block.querySelector('.gf-lrc-data');
    if (!button || !dataEl || button.dataset.bound) { return; }
    button.dataset.bound = '1';

    button.addEventListener('click', function () {
      var data;
      try {
        data = JSON.parse(dataEl.textContent);
      } catch (error) {
        return;
      }
      var lrc = String(data.lrc || '').trim();
      if (!lrc) { return; }

      var blob = new Blob([lrc], { type: 'text/plain;charset=utf-8' });
      var url = URL.createObjectURL(blob);
      var link = document.createElement('a');
      link.href = url;
      link.download = data.filename || 'lyrics.lrc';
      document.body.appendChild(link);
      link.click();
      setTimeout(function () {
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
      }, 200);

      button.classList.add('gf-lrc-download--done');
      setTimeout(function () {
        button.classList.remove('gf-lrc-download--done');
      }, 1800);
    });
  }

  /* ---------- 歌词滚动同步 ---------- */
  function bindSync(block) {
    if (block.dataset.syncBound) { return; }
    block.dataset.syncBound = '1';

    var lines = Array.prototype.slice.call(block.querySelectorAll('.gf-lyric-line[data-time]'));
    if (!lines.length) { return; }

    var scope = block.closest('[data-gf-song]') || block.closest('.gf-entry') || document;
    var localAudio = scope.querySelector('[data-gf-audio] audio, .gf-audio audio') || scope.querySelector('audio');
    var audio = localAudio || document.querySelector('.gf-audio audio, .gf-entry audio');
    var body = block.querySelector('.gf-lyrics-body');
    var timeButton = block.querySelector('.gf-lyrics-toggle');

    if (timeButton) {
      timeButton.addEventListener('click', function () {
        block.classList.toggle('show-time');
      });
    }

    function activate(index) {
      lines.forEach(function (line, i) {
        line.classList.toggle('active', i === index);
      });
      var current = lines[index];
      if (current && body) {
        var target = current.offsetTop - (body.clientHeight / 2) + (current.offsetHeight / 2);
        body.scrollTop = Math.max(0, target);
      }
    }

    lines.forEach(function (line, index) {
      line.addEventListener('click', function () {
        var time = parseFloat(line.getAttribute('data-time'));
        if (!audio || isNaN(time)) { return; }
        audio.currentTime = time;
        if (audio.paused) {
          var playing = audio.play();
          if (playing && typeof playing.catch === 'function') {
            playing.catch(function () {});
          }
        }
        activate(index);
      });
    });

    if (!audio) { return; }

    function sync() {
      var now = audio.currentTime;
      var index = -1;
      for (var i = 0; i < lines.length; i++) {
        if (parseFloat(lines[i].getAttribute('data-time')) <= now + 0.12) {
          index = i;
        } else {
          break;
        }
      }
      if (index >= 0) { activate(index); }
    }

    audio.addEventListener('timeupdate', sync);
    audio.addEventListener('seeked', sync);
  }

  function init() {
    var blocks = document.querySelectorAll('.gf-lyrics');
    Array.prototype.forEach.call(blocks, function (block) {
      bindDownload(block);
      bindSync(block);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
