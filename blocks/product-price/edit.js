/**
 * Product Price Block Edit Component
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { 
    PanelBody, 
    ToggleControl,
    Notice
} = wp.components;
const { __ } = wp.i18n;

const DigiCommerceProductPriceEdit = ({ attributes, setAttributes }) => {
    const { showVariations } = attributes;

    // WordPress automatically handles ALL styling including textAlign and fontSize via useBlockProps
    const blockProps = useBlockProps({ className: 'dc' });

    // Preview: the chosen option, or the lowest price after From.
    const renderPreviewPrice = () => (
        showVariations ? (
            <p className="dc-price-hero">$99.00<small>{__('a year', 'digicommerce')}</small></p>
        ) : (
            <p className="dc-price-hero"><small className="dc-price-from">{__('From', 'digicommerce')}</small> $59.00<small>{__('a year', 'digicommerce')}</small></p>
        )
    );

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Settings', 'digicommerce')} initialOpen={true}>
					<div style={{ marginBottom: '1rem' }}>
						<Notice status="warning" isDismissible={false}>
							<p style={{ margin: 0 }}>{__('This is a preview. The actual product price will be displayed on the frontend.', 'digicommerce')}</p>
						</Notice>
					</div>

                    <ToggleControl
                        label={__('Follow the chosen option', 'digicommerce')}
                        checked={showVariations}
                        onChange={(value) => setAttributes({ showVariations: value })}
                        help={__('When off, a product with several prices shows its lowest price after From.', 'digicommerce')}
						__nextHasNoMarginBottom={true}
                    />
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                {renderPreviewPrice()}
            </div>
        </>
    );
};

export default DigiCommerceProductPriceEdit;