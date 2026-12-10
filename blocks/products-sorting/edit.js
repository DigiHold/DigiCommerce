/**
 * Products Sorting Block Edit Component
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { 
    PanelBody, 
    ToggleControl,
    TextControl,
    Notice
} = wp.components;
const { __ } = wp.i18n;

const DigiCommerceProductsSortingEdit = ({ attributes, setAttributes }) => {
    const { showLabel, labelText } = attributes;

    const blockProps = useBlockProps({ className: 'dc' });

    // Sample sorting options for preview
    const sortOptions = [
        { value: 'date', label: __('Latest', 'digicommerce') },
        { value: 'date-asc', label: __('Oldest', 'digicommerce') },
        { value: 'title', label: __('Name, A to Z', 'digicommerce') },
        { value: 'title-desc', label: __('Name, Z to A', 'digicommerce') },
        { value: 'price', label: __('Price, low to high', 'digicommerce') },
        { value: 'price-desc', label: __('Price, high to low', 'digicommerce') }
    ];

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Settings', 'digicommerce')} initialOpen={true}>
                    <div style={{ marginBottom: '1rem' }}>
                        <Notice status="warning" isDismissible={false}>
                            <p style={{ margin: 0 }}>{__('This is a preview. On the site, the order changes as soon as a buyer picks one.', 'digicommerce')}</p>
                        </Notice>
                    </div>

                    <ToggleControl
                        label={__('Show the label', 'digicommerce')}
                        checked={showLabel}
                        onChange={(value) => setAttributes({ showLabel: value })}
                        help={__('Screen readers read the label either way.', 'digicommerce')}
						__nextHasNoMarginBottom={true}
                    />

                    {showLabel && (
                        <TextControl
                            label={__('Label', 'digicommerce')}
                            value={labelText}
                            onChange={(value) => setAttributes({ labelText: value })}
                            placeholder={__('Sort by', 'digicommerce')}
                        />
                    )}
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                <form className="dc-field dc-sort digicommerce-products-sorting__form">
                    {showLabel && (
                        <label 
                            htmlFor="digicommerce-orderby-preview" 
                            className="digicommerce-products-sorting__label"
                        >
                            {(labelText || __('Sort by', 'digicommerce')).replace(/:$/, '')}
                        </label>
                    )}
                    
                    <select 
                        id="digicommerce-orderby-preview"
                        className="digicommerce-products-sorting__select"
                        aria-label={showLabel ? undefined : (labelText || __('Sort by', 'digicommerce'))}
                        disabled
                    >
                        {sortOptions.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                </form>
            </div>
        </>
    );
};

export default DigiCommerceProductsSortingEdit;