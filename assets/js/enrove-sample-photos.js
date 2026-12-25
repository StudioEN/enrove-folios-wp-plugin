/**
 * The page editor's canvas, while the sample photos are not on this site
 * (Themes\Sample_Images): a stand-in picture in the place of each missing one.
 * Only what is drawn changes; the block keeps the photo's address.
 */
(function () {
  'use strict'

  var config = window.ENROVE_SAMPLE_PHOTOS
  if (!config) return

  // Capture, as error events do not bubble.
  document.addEventListener('error', function (event) {
    var image = event.target
    if (image instanceof HTMLImageElement && image.src.indexOf(config.folder) !== -1) {
      image.src = config.standIn
    }
  }, true)
})()
