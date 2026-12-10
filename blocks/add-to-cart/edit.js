/**
 * Add to Cart Block Edit Component
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { 
    PanelBody, 
    TextControl,
    ToggleControl,
    Notice
} = wp.components;
const { __ } = wp.i18n;

const DigiCommerceAddToCartEdit = ({ attributes, setAttributes }) => {
    const { 
        buttonText, 
        showVariationLabels
    } = attributes;

    const blockProps = useBlockProps({ className: 'dc' });

    // Mock price options for the preview
    const mockVariations = [
        { name: __('Starter', 'digicommerce'), price: '$59.00', terms: __('1 site, renews every year', 'digicommerce') },
        { name: __('Business', 'digicommerce'), price: '$99.00', terms: __('5 sites, 14 days free, then every year', 'digicommerce'), isDefault: true },
        { name: __('Agency', 'digicommerce'), price: '$149.00', regular: '$199.00', terms: __('20 sites, renews every year', 'digicommerce') }
    ];

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Settings', 'digicommerce')} initialOpen={true}>
					<div style={{ marginBottom: '1rem' }}>
						<Notice status="warning" isDismissible={false}>
							<p style={{ margin: 0 }}>{__('This is a preview. The actual add to cart functionality will work on the frontend.', 'digicommerce')}</p>
						</Notice>
					</div>
                    
                    <TextControl
                        label={__('Button text', 'digicommerce')}
                        value={buttonText}
                        onChange={(value) => setAttributes({ buttonText: value })}
                        placeholder={__('Add to cart', 'digicommerce')}
                        help={__('Left empty, the button says what the chosen price does: add to cart, buy now or start the free trial.', 'digicommerce')}
                    />

                    <ToggleControl
                        label={__('Show the title of the choices', 'digicommerce')}
                        checked={showVariationLabels}
                        onChange={(value) => setAttributes({ showVariationLabels: value })}
                        help={__('Choose a license, a plan or an option, above the prices. Screen readers read it either way.', 'digicommerce')}
                        __nextHasNoMarginBottom={true}
                    />
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                <form className="dc-buy-form digicommerce-add-to-cart">
                    <fieldset className="dc-fieldset">
                        <legend className={showVariationLabels ? 'dc-legend' : 'dc-legend dc-visually-hidden'}>
                            {__('Choose a license', 'digicommerce')}
                        </legend>
                        <ul className="dc-choices">
                            {mockVariations.map((variation, index) => (
                                <li key={index}>
                                    <label>
                                        <input type="radio" name="price_variation" defaultChecked={variation.isDefault} tabIndex={-1} />
                                        <span className="dc-line-name">{variation.name}</span>
                                        <span className="dc-line-amount">
                                            {variation.regular && <s>{variation.regular}</s>}
                                            {variation.price}
                                        </span>
                                        <span className="dc-choice-terms">{variation.terms}</span>
                                    </label>
                                </li>
                            ))}
                        </ul>
                    </fieldset>

                    <button type="button" className="dc-button is-block" tabIndex={-1}>
                        {buttonText || __('Start the free trial', 'digicommerce')}
                    </button>
                    <p className="dc-buy-after">{__('Nothing to pay for 14 days, then $99.00 a year. Cancel any time from your account.', 'digicommerce')}</p>
                </form>
            </div>
        </>
    );
};

export default DigiCommerceAddToCartEdit;