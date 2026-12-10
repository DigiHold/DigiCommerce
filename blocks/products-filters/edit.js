/**
 * Products Filters Block Edit Component
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { 
    PanelBody, 
    ToggleControl,
    TextControl,
    SelectControl,
    Notice
} = wp.components;
const { __ } = wp.i18n;

const DigiCommerceProductsFiltersEdit = ({ attributes, setAttributes }) => {
    const { 
        showCategories, 
        showTags, 
        showCount, 
        categoriesTitle, 
        tagsTitle,
        filterStyle 
    } = attributes;

    const blockProps = useBlockProps({ className: 'dc' });

    // Sample data for preview
    const sampleCategories = [
        { id: 1, name: __('Plugins', 'digicommerce'), count: 2 },
        { id: 2, name: __('Ebooks', 'digicommerce'), count: 1 },
        { id: 3, name: __('Courses', 'digicommerce'), count: 1 }
    ];
    const sampleTags = [
        { id: 1, name: __('Photography', 'digicommerce'), count: 2 },
        { id: 2, name: __('Beginners', 'digicommerce'), count: 1 }
    ];

    const count = (item) => (showCount ? <span className="dc-count"> {item.count}</span> : null);

    const renderCheckboxFilters = (items, title) => (
        <fieldset className="dc-fieldset">
            <legend className="dc-legend">{title}</legend>
            {items.map((item) => (
                <label key={item.id} className="dc-check">
                    <input type="checkbox" disabled />
                    <span>{item.name}{count(item)}</span>
                </label>
            ))}
        </fieldset>
    );

    const renderDropdownFilter = (items, title, placeholder) => (
        <div className="dc-field">
            <label>{title}</label>
            <select disabled>
                <option>{placeholder}</option>
                {items.map((item) => (
                    <option key={item.id}>{item.name}{showCount ? ` (${item.count})` : ''}</option>
                ))}
            </select>
        </div>
    );

    const renderLinks = () => {
        const items = [...(showCategories ? sampleCategories : []), ...(showTags ? sampleTags : [])];
        return (
            <nav className="dc-filter" aria-label={__('Categories', 'digicommerce')}>
                <ul>
                    <li><a href="#" aria-current="page" onClick={(e) => e.preventDefault()}>{__('All', 'digicommerce')}{count({ count: 4 })}</a></li>
                    {items.map((item) => (
                        <li key={`${item.name}`}><a href="#" onClick={(e) => e.preventDefault()}>{item.name}{count(item)}</a></li>
                    ))}
                </ul>
            </nav>
        );
    };

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Filter settings', 'digicommerce')} initialOpen={true}>
                    <div style={{ marginBottom: '1rem' }}>
                        <Notice status="warning" isDismissible={false}>
                            <p style={{ margin: 0 }}>{__('This is a preview. On the site, the filters narrow the products of the page.', 'digicommerce')}</p>
                        </Notice>
                    </div>

                    <SelectControl
                        label={__('Style', 'digicommerce')}
                        value={filterStyle}
                        options={[
                            { label: __('Checkboxes', 'digicommerce'), value: 'checkboxes' },
                            { label: __('Lists', 'digicommerce'), value: 'dropdown' },
                            { label: __('Links in a row', 'digicommerce'), value: 'links' }
                        ]}
                        onChange={(value) => setAttributes({ filterStyle: value })}
                    />

                    <ToggleControl
                        label={__('Show the categories', 'digicommerce')}
                        checked={showCategories}
                        onChange={(value) => setAttributes({ showCategories: value })}
						__nextHasNoMarginBottom={true}
                    />

                    {showCategories && (
                        <TextControl
                            label={__('Title of the categories', 'digicommerce')}
                            value={categoriesTitle}
                            onChange={(value) => setAttributes({ categoriesTitle: value })}
                            placeholder={__('Categories', 'digicommerce')}
                        />
                    )}

                    <ToggleControl
                        label={__('Show the tags', 'digicommerce')}
                        checked={showTags}
                        onChange={(value) => setAttributes({ showTags: value })}
						__nextHasNoMarginBottom={true}
                    />

                    {showTags && (
                        <TextControl
                            label={__('Title of the tags', 'digicommerce')}
                            value={tagsTitle}
                            onChange={(value) => setAttributes({ tagsTitle: value })}
                            placeholder={__('Tags', 'digicommerce')}
                        />
                    )}

                    <ToggleControl
                        label={__('Show the number of products', 'digicommerce')}
                        checked={showCount}
                        onChange={(value) => setAttributes({ showCount: value })}
                        help={__('The number of products next to each category or tag.', 'digicommerce')}
						__nextHasNoMarginBottom={true}
                    />
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                {filterStyle === 'links' ? renderLinks() : (
                    <form className="dc-filter-form digicommerce-products-filters__form">
                        {showCategories && (filterStyle === 'checkboxes'
                            ? renderCheckboxFilters(sampleCategories, categoriesTitle || __('Categories', 'digicommerce'))
                            : renderDropdownFilter(sampleCategories, categoriesTitle || __('Categories', 'digicommerce'), __('All categories', 'digicommerce')))}
                        {showTags && (filterStyle === 'checkboxes'
                            ? renderCheckboxFilters(sampleTags, tagsTitle || __('Tags', 'digicommerce'))
                            : renderDropdownFilter(sampleTags, tagsTitle || __('Tags', 'digicommerce'), __('All tags', 'digicommerce')))}
                        <div className="dc-filter-actions">
                            <button type="button" className="dc-button-secondary" disabled>
                                {__('Apply the filters', 'digicommerce')}
                            </button>
                        </div>
                    </form>
                )}
            </div>
        </>
    );
};

export default DigiCommerceProductsFiltersEdit;