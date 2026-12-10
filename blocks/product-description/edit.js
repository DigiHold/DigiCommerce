/**
 * Product Description Block Edit Component
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { 
    PanelBody, 
    Notice
} = wp.components;
const { __ } = wp.i18n;

const DigiCommerceProductDescriptionEdit = ({ attributes, setAttributes }) => {
    const blockProps = useBlockProps({ className: 'dc dc-buy-lead' });

    // Fake data for editor preview
    const fakeDescription = __('A PDF workbook to practice light and exposure with the camera you already own.', 'digicommerce');

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Settings', 'digicommerce')} initialOpen={true}>
					<div style={{ marginBottom: '1rem' }}>
						<Notice status="warning" isDismissible={false}>
							<p style={{ margin: 0 }}>{__('This is a preview. The actual product description will be displayed on the frontend.', 'digicommerce')}</p>
						</Notice>
					</div>
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                <p>{fakeDescription}</p>
            </div>
        </>
    );
};

export default DigiCommerceProductDescriptionEdit;