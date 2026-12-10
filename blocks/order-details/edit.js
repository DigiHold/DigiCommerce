/**
 * Order Details Block Edit Component: a preview of the downloads, the license key and the receipt.
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { PanelBody, Notice } = wp.components;
const { __ } = wp.i18n;

const DigiCommerceOrderDetailsEdit = () => {
    const blockProps = useBlockProps({ className: 'dc-editor-thanks dc-editor-details' });

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Settings', 'digicommerce')} initialOpen={true}>
                    <Notice status="info" isDismissible={false}>
                        <p style={{ margin: 0 }}>
                            {__('This is a preview. The thank you page shows the files, the license keys and the receipt of the order.', 'digicommerce')}
                        </p>
                    </Notice>
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                <div>
                    <h2>{__('Downloads', 'digicommerce')}</h2>
                    <div className="dc-editor-line">
                        <div>
                            <strong>product-files.zip</strong>
                            <span className="dc-editor-muted">{__('Product name, version 1.0.0, 4.8 MB', 'digicommerce')}</span>
                        </div>
                        <span className="dc-editor-button is-quiet">{__('Download', 'digicommerce')}</span>
                    </div>
                    <h2>{__('License key', 'digicommerce')}</h2>
                    <code className="dc-editor-code">XXXX-XXXX-XXXX-XXXX</code>
                </div>
                <div className="dc-editor-receipt">
                    <h2>{__('Order #0001', 'digicommerce')}</h2>
                    <div className="dc-editor-line">
                        <strong>{__('Product name', 'digicommerce')}</strong>
                        <strong>$59.00</strong>
                    </div>
                    <div className="dc-editor-line">
                        <span>{__('Subtotal', 'digicommerce')}</span>
                        <span>$59.00</span>
                    </div>
                    <div className="dc-editor-line is-total">
                        <strong>{__('Total paid', 'digicommerce')}</strong>
                        <strong>$59.00</strong>
                    </div>
                </div>
            </div>
        </>
    );
};

export default DigiCommerceOrderDetailsEdit;
