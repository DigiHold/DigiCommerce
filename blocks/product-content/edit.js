/**
 * Product Content Block Edit Component
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { 
    PanelBody, 
    ToggleControl,
    TextControl,
    Notice
} = wp.components;
const { __ } = wp.i18n;

const DigiCommerceProductContentEdit = ({ attributes, setAttributes }) => {
    const { showTitle, title } = attributes;

    const blockProps = useBlockProps({ className: 'dc' });

    // Fake content for editor preview
    const paragraphs = [
        __('Each chapter starts with one idea about light or exposure, then gives you a short exercise to shoot the same day. You keep your photos next to the page and compare them with the examples at the end of the chapter.', 'digicommerce'),
        __('The workbook follows the course lesson by lesson, and it works on its own with any camera or phone.', 'digicommerce'),
    ];

    const renderPreviewContent = () => (
        <section className="dc-section">
            {showTitle && (
                <h2 className="digicommerce-product-content__title">{title || __('About this product', 'digicommerce')}</h2>
            )}
            <div className="dc-prose digicommerce-product-content__body">
                {paragraphs.map((text, index) => <p key={index}>{text}</p>)}
            </div>
        </section>
    );

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Settings', 'digicommerce')} initialOpen={true}>
					<div style={{ marginBottom: '1rem' }}>
						<Notice status="warning" isDismissible={false}>
							<p style={{ margin: 0 }}>{__('This is a preview. The actual product content will be displayed on the frontend.', 'digicommerce')}</p>
						</Notice>
					</div>
                    
                    <ToggleControl
                        label={__('Show the title', 'digicommerce')}
                        checked={showTitle}
                        onChange={(value) => setAttributes({ showTitle: value })}
						__nextHasNoMarginBottom={true}
                    />

                    {showTitle && (
                        <TextControl
                            label={__('Title', 'digicommerce')}
                            value={title}
                            placeholder={__('About this product', 'digicommerce')}
                            onChange={(value) => setAttributes({ title: value })}
                            __nextHasNoMarginBottom={true}
                        />
                    )}
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                {renderPreviewContent()}
            </div>
        </>
    );
};

export default DigiCommerceProductContentEdit;