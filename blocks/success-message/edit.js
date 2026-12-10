/**
 * Success Message Block Edit Component
 */

const { useBlockProps, InspectorControls, RichText } = wp.blockEditor;
const { PanelBody, ToggleControl, TextControl, Notice } = wp.components;
const { __ } = wp.i18n;
const { useState } = wp.element;

const DigiCommerceSuccessMessageEdit = ({ attributes, setAttributes }) => {
    const {
        successTitle,
        successMessage,
        expiredTitle,
        expiredMessage,
        expiredButtonText
    } = attributes;

    const [isExpiredView, setIsExpiredView] = useState(false);

    const blockProps = useBlockProps({ className: 'dc-editor-thanks' });

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Preview', 'digicommerce')} initialOpen={true}>
                    <Notice status="info" isDismissible={false}>
                        <p style={{ margin: 0 }}>
                            {__('In the texts, {name}, {number}, {date} and {email} become the first name of the buyer, the order number, its date and the email address.', 'digicommerce')}
                        </p>
                    </Notice>
                    <ToggleControl
                        label={__('Show the expired link', 'digicommerce')}
                        checked={isExpiredView}
                        onChange={(value) => setIsExpiredView(value)}
                        help={__('What a buyer sees when the link of the order no longer opens it.', 'digicommerce')}
                        __nextHasNoMarginBottom={true}
                    />
                </PanelBody>

                <PanelBody title={__('Expired link', 'digicommerce')} initialOpen={false}>
                    <TextControl
                        label={__('Button text', 'digicommerce')}
                        value={expiredButtonText}
                        onChange={(value) => setAttributes({ expiredButtonText: value })}
                        placeholder={__('Go to your account', 'digicommerce')}
                        __nextHasNoMarginBottom={true}
                    />
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                {!isExpiredView ? (
                    <>
                        <RichText
                            tagName="h1"
                            className="dc-editor-title"
                            value={successTitle}
                            onChange={(value) => setAttributes({ successTitle: value })}
                            placeholder={__('Payment received', 'digicommerce')}
                            allowedFormats={['core/bold', 'core/italic']}
                        />
                        <RichText
                            tagName="p"
                            className="dc-editor-muted"
                            value={successMessage}
                            onChange={(value) => setAttributes({ successMessage: value })}
                            placeholder={__('Order {number} of {date}. The receipt and the download links also went to {email}.', 'digicommerce')}
                            allowedFormats={['core/bold', 'core/italic', 'core/link']}
                        />
                    </>
                ) : (
                    <>
                        <RichText
                            tagName="h1"
                            className="dc-editor-title"
                            value={expiredTitle}
                            onChange={(value) => setAttributes({ expiredTitle: value })}
                            placeholder={__('Your session has expired', 'digicommerce')}
                            allowedFormats={['core/bold', 'core/italic']}
                        />
                        <RichText
                            tagName="p"
                            value={expiredMessage}
                            onChange={(value) => setAttributes({ expiredMessage: value })}
                            placeholder={__('Log in to your account to see your orders and download their files.', 'digicommerce')}
                            allowedFormats={['core/bold', 'core/italic']}
                        />
                        <span className="dc-editor-button">{expiredButtonText || __('Go to your account', 'digicommerce')}</span>
                    </>
                )}
            </div>
        </>
    );
};

export default DigiCommerceSuccessMessageEdit;
