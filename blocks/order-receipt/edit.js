/**
 * Order Receipt Block Edit Component: a preview of the invoice of the order.
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { PanelBody, Notice } = wp.components;
const { __ } = wp.i18n;

const DigiCommerceOrderReceiptEdit = () => {
    const blockProps = useBlockProps({ className: 'dc-editor-thanks dc-editor-invoice' });

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Settings', 'digicommerce')} initialOpen={true}>
                    <Notice status="info" isDismissible={false}>
                        <p style={{ margin: 0 }}>
                            {__('This is a preview. The thank you page shows who is billed, who sells, and the invoice as a PDF.', 'digicommerce')}
                        </p>
                    </Notice>
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                <h2>{__('Invoice #0001', 'digicommerce')}</h2>
                <div className="dc-editor-parties">
                    <div>
                        <span className="dc-editor-muted">{__('Billed to', 'digicommerce')}</span>
                        <span>{__('Customer name', 'digicommerce')}</span>
                        <span>{__('Customer address', 'digicommerce')}</span>
                    </div>
                    <div>
                        <span className="dc-editor-muted">{__('Sold by', 'digicommerce')}</span>
                        <span>{__('Your business name', 'digicommerce')}</span>
                        <span>{__('Your business address', 'digicommerce')}</span>
                    </div>
                </div>
                <span className="dc-editor-button is-quiet">{__('Download the invoice', 'digicommerce')}</span>
            </div>
        </>
    );
};

export default DigiCommerceOrderReceiptEdit;
