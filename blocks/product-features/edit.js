/**
 * Product Features Block Edit Component
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { 
    PanelBody, 
    ToggleControl,
    TextControl,
    Notice
} = wp.components;
const { __ } = wp.i18n;

const DigiCommerceProductFeaturesEdit = ({ attributes, setAttributes }) => {
    const { showTitle, title, showBorders, alternateRows } = attributes;

    // Same classes as the page: rules by default, without them or with every other line on the ground.
    const cssClasses = ['dc', 'dc-product-facts'];
    if (!showBorders) {
        cssClasses.push('is-plain');
    }
    if (alternateRows) {
        cssClasses.push('is-striped');
    }

    const blockProps = useBlockProps({
        className: cssClasses.join(' ')
    });

    const displayTitle = title || __('What you get', 'digicommerce');

    // Fake data for editor preview
    const fakeFeatures = [
        { name: __('Format', 'digicommerce'), text: __('PDF, 64 pages', 'digicommerce') },
        { name: __('Delivery', 'digicommerce'), text: __('Download link by email', 'digicommerce') },
        { name: __('Updates', 'digicommerce'), text: __('Free for a year', 'digicommerce') },
        { name: __('Refund', 'digicommerce'), text: __('Within 14 days', 'digicommerce') }
    ];

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Settings', 'digicommerce')} initialOpen={true}>
					<div style={{ marginBottom: '1rem' }}>
						<Notice status="warning" isDismissible={false}>
							<p style={{ margin: 0 }}>{__('This is a preview. The actual product features will be displayed on the frontend.', 'digicommerce')}</p>
						</Notice>
					</div>
                    
                    <ToggleControl
                        label={__('Show the title', 'digicommerce')}
                        checked={showTitle}
                        onChange={(value) => setAttributes({ showTitle: value })}
                        help={__('A title above the list of features.', 'digicommerce')}
						__nextHasNoMarginBottom={true}
                    />

                    {showTitle && (
                        <TextControl
                            label={__('Title', 'digicommerce')}
                            value={title}
                            onChange={(value) => setAttributes({ title: value })}
                            placeholder={__('What you get', 'digicommerce')}
                            help={__('Left empty, the title reads What you get.', 'digicommerce')}
                        />
                    )}

                    <ToggleControl
                        label={__('Rules between the lines', 'digicommerce')}
                        checked={showBorders}
                        onChange={(value) => setAttributes({ showBorders: value })}
                        help={__('A thin line under each feature.', 'digicommerce')}
						__nextHasNoMarginBottom={true}
                    />

                    <ToggleControl
                        label={__('Shade every other line', 'digicommerce')}
                        checked={alternateRows}
                        onChange={(value) => setAttributes({ alternateRows: value })}
                        help={__('Every other feature sits on a light ground.', 'digicommerce')}
						__nextHasNoMarginBottom={true}
                    />
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                <section className="dc-section">
                    {showTitle && (
                        <h2 className="digicommerce-product-features__title">{displayTitle}</h2>
                    )}
                    <dl className="dc-facts">
                        {fakeFeatures.map((feature, index) => (
                            <wp.element.Fragment key={index}>
                                <dt>{feature.name}</dt>
                                <dd>{feature.text}</dd>
                            </wp.element.Fragment>
                        ))}
                    </dl>
                </section>
            </div>
        </>
    );
};

export default DigiCommerceProductFeaturesEdit;