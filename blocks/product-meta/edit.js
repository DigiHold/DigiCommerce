/**
 * Product Meta Block Edit Component
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { 
    PanelBody, 
    ToggleControl,
    SelectControl,
    TextControl,
    Notice
} = wp.components;
const { __ } = wp.i18n;

const LAYOUT_OPTIONS = [
    { label: __('Facts, one per line', 'digicommerce'), value: 'stacked' },
    { label: __('On one line', 'digicommerce'), value: 'inline' },
    { label: __('Trail above the product', 'digicommerce'), value: 'crumbs' }
];

const DigiCommerceProductMetaEdit = ({ attributes, setAttributes }) => {
    const { showCategories, showTags, layout, separator } = attributes;

    // WordPress automatically handles ALL styling including textAlign and fontSize via useBlockProps
    const blockProps = useBlockProps({
        className: `dc digicommerce-meta-layout-${layout}`
    });

    // Fake data for editor preview
    const fakeCategories = [__('Ebooks', 'digicommerce')];
    const fakeTags = [__('Photography', 'digicommerce'), __('Beginners', 'digicommerce')];

    const links = (names) => names.map((name, index) => (
        <wp.element.Fragment key={index}>
            <a href="#" onClick={(e) => e.preventDefault()}>{name}</a>
            {index < names.length - 1 && separator}
        </wp.element.Fragment>
    ));

    const renderPreviewMeta = () => {
        if (layout === 'crumbs') {
            return (
                <nav className="dc-crumbs" aria-label={__('Breadcrumb', 'digicommerce')}>
                    <p><a href="#" onClick={(e) => e.preventDefault()}>{__('Shop', 'digicommerce')}</a> / <a href="#" onClick={(e) => e.preventDefault()}>{fakeCategories[0]}</a></p>
                </nav>
            );
        }
        if (!showCategories && !showTags) {
            return (
                <p className="dc-muted">
                    {__('Turn on the categories or the tags in the settings of the block.', 'digicommerce')}
                </p>
            );
        }
        return (
            <dl className={layout === 'inline' ? 'dc-meta-inline' : 'dc-facts'}>
                {showCategories && (
                    <>
                        <dt>{__('Category', 'digicommerce')}</dt>
                        <dd>{links(fakeCategories)}</dd>
                    </>
                )}
                {showTags && (
                    <>
                        <dt>{__('Tags', 'digicommerce')}</dt>
                        <dd>{links(fakeTags)}</dd>
                    </>
                )}
            </dl>
        );
    };

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Settings', 'digicommerce')} initialOpen={true}>
					<div style={{ marginBottom: '1rem' }}>
						<Notice status="warning" isDismissible={false}>
							<p style={{ margin: 0 }}>{__('This is a preview. The actual product categories and tags will be displayed on the frontend.', 'digicommerce')}</p>
						</Notice>
					</div>
                    
                    <ToggleControl
                        label={__('Show the categories', 'digicommerce')}
                        checked={showCategories}
                        onChange={(value) => setAttributes({ showCategories: value })}
                        help={__('Display product categories.', 'digicommerce')}
						__nextHasNoMarginBottom={true}
                    />

                    <ToggleControl
                        label={__('Show the tags', 'digicommerce')}
                        checked={showTags}
                        onChange={(value) => setAttributes({ showTags: value })}
                        help={__('Display product tags.', 'digicommerce')}
						__nextHasNoMarginBottom={true}
                    />

                    <SelectControl
                        label={__('Layout', 'digicommerce')}
                        value={layout}
                        options={LAYOUT_OPTIONS}
                        onChange={(value) => setAttributes({ layout: value })}
                        help={__('Choose how to display the meta information.', 'digicommerce')}
                    />

                    <TextControl
                        label={__('Separator', 'digicommerce')}
                        value={separator}
                        onChange={(value) => setAttributes({ separator: value })}
                        placeholder=", "
                        help={__('Character(s) used to separate multiple terms.', 'digicommerce')}
                    />
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                {renderPreviewMeta()}
            </div>
        </>
    );
};

export default DigiCommerceProductMetaEdit;