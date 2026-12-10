// Product images: a thumbnail shows its image in the large frame, a click on the large image opens every image in the lightbox.
document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('[data-dc-gallery]').forEach((gallery) => {
		const frame = gallery.querySelector('.dc-gallery-frame');
		const main = gallery.querySelector('.dc-gallery-main');
		const thumbs = Array.from(gallery.querySelectorAll('.dc-gallery-thumbs button'));
		const zoom = frame && frame.tagName === 'A';
		let current = 0;

		if (!frame || !main) {
			return;
		}

		thumbs.forEach((thumb, index) => {
			thumb.addEventListener('click', () => {
				current = index;
				main.src = thumb.dataset.large;
				main.alt = thumb.dataset.alt || '';
				main.width = thumb.dataset.width;
				main.height = thumb.dataset.height;
				if (zoom) {
					frame.href = thumb.dataset.full;
					frame.dataset.pswpWidth = thumb.dataset.width;
					frame.dataset.pswpHeight = thumb.dataset.height;
				}
				thumbs.forEach((other) => other.removeAttribute('aria-current'));
				thumb.setAttribute('aria-current', 'true');
			});
		});

		if (!zoom || typeof PhotoSwipeLightbox === 'undefined' || typeof PhotoSwipe === 'undefined') {
			return;
		}

		const slides = thumbs.length
			? thumbs.map((thumb) => ({
				src: thumb.dataset.full,
				width: Number(thumb.dataset.width),
				height: Number(thumb.dataset.height),
				alt: thumb.dataset.alt || '',
			}))
			: [{ src: frame.href, width: Number(frame.dataset.pswpWidth), height: Number(frame.dataset.pswpHeight), alt: main.alt }];

		const lightbox = new PhotoSwipeLightbox({ dataSource: slides, pswpModule: PhotoSwipe });
		lightbox.init();

		frame.addEventListener('click', (event) => {
			event.preventDefault();
			lightbox.loadAndOpen(current);
		});
	});
});
