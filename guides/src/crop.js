// <div class="shot" data-crop="x0 y0 x1 y1"><img src="..."></div>
// Crop is in fractions of the full screenshot (0..1). Sizes the box to the crop.
document.querySelectorAll('.shot[data-crop]').forEach((box) => {
  const [x0, y0, x1, y1] = box.dataset.crop.split(/\s+/).map(Number);
  const img = box.querySelector('img');
  const place = () => {
    const W = img.naturalWidth, H = img.naturalHeight;
    box.style.aspectRatio = ((x1 - x0) * W) / ((y1 - y0) * H);
    img.style.width = 100 / (x1 - x0) + '%';
    img.style.left = (-x0 / (x1 - x0)) * 100 + '%';
    img.style.top = (-y0 / (y1 - y0)) * 100 + '%';
  };
  img.complete ? place() : img.addEventListener('load', place);
});
