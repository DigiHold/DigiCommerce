/**
 * Product Gallery Block Edit Component
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { 
    PanelBody, 
    ToggleControl,
    SelectControl,
    Notice
} = wp.components;
const { __ } = wp.i18n;
const { useState } = wp.element;

const THUMBNAIL_POSITION_OPTIONS = [
    { label: __('Under the image', 'digicommerce'), value: 'bottom' },
    { label: __('Above the image', 'digicommerce'), value: 'top' }
];

const DigiCommerceProductGalleryEdit = ({ attributes, setAttributes }) => {
    const { showThumbnails, thumbnailsPosition, enableLightbox } = attributes;
    const [activeImageIndex, setActiveImageIndex] = useState(0);

    // Four images stand in for the product's own: plain frames, the chosen one a shade darker.
    const shades = ['#e9e7e2', '#dedbd4', '#e4e1da', '#d8d5ce'];

    const blockProps = useBlockProps({
        className: 'dc product-gallery'
    });

    const frame = (index) => (
        <span
            className="dc-gallery-main"
            style={{ display: 'block', background: shades[index] }}
            aria-hidden="true"
        />
    );

    const thumbnails = showThumbnails ? (
        <ul className="dc-gallery-thumbs">
            {shades.map((shade, index) => (
                <li key={index}>
                    <button
                        type="button"
                        aria-current={index === activeImageIndex ? 'true' : undefined}
                        aria-label={__('Show this image', 'digicommerce')}
                        onClick={() => setActiveImageIndex(index)}
                    >
                        <span style={{ display: 'block', aspectRatio: '4 / 3', background: shade }} />
                    </button>
                </li>
            ))}
        </ul>
    ) : null;

    const renderGallery = () => (
        <div className={thumbnailsPosition === 'top' ? 'dc-gallery is-thumbs-top' : 'dc-gallery'}>
            <div className="dc-gallery-frame">{frame(activeImageIndex)}</div>
            {thumbnails}
        </div>
    );

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Gallery settings', 'digicommerce')} initialOpen={true}>
					<div style={{ marginBottom: '1rem' }}>
						<Notice status="warning" isDismissible={false}>
							<p style={{ margin: 0 }}>{__('This is a preview with plain frames. The images of the product show on the site.', 'digicommerce')}</p>
						</Notice>
					</div>
                    
                    <ToggleControl
                        label={__('Show the thumbnails', 'digicommerce')}
                        checked={showThumbnails}
                        onChange={(value) => setAttributes({ showThumbnails: value })}
                        help={__('A click on a thumbnail shows its image in the large frame.', 'digicommerce')}
						__nextHasNoMarginBottom={true}
                    />

                    {showThumbnails && (
                        <SelectControl
                            label={__('Place of the thumbnails', 'digicommerce')}
                            value={thumbnailsPosition}
                            options={THUMBNAIL_POSITION_OPTIONS}
                            onChange={(value) => setAttributes({ thumbnailsPosition: value })}
                            help={__('Under or above the large image.', 'digicommerce')}
                        />
                    )}

                    <ToggleControl
                        label={__('Open the large image in a lightbox', 'digicommerce')}
                        checked={enableLightbox}
                        onChange={(value) => setAttributes({ enableLightbox: value })}
                        help={__('A click on the large image shows every image in full size.', 'digicommerce')}
						__nextHasNoMarginBottom={true}
                    />
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                {renderGallery()}
            </div>
        </>
    );
};

export default DigiCommerceProductGalleryEdit;