/**
 * Products Grid Block Edit Component
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { 
    PanelBody, 
    RangeControl,
    ToggleControl,
    Notice
} = wp.components;
const { __ } = wp.i18n;

const DigiCommerceProductsGridEdit = ({ attributes, setAttributes }) => {
    const { 
        columns, 
        rows, 
        showPagination, 
        showImage, 
        showTitle, 
        showPrice, 
        showButton 
    } = attributes;

    const blockProps = useBlockProps({ className: 'dc' });

    // Fake products for the preview: plain frames stand in for the images of the shop.
    const generateFakeProducts = () => {
        const productCount = Math.min(columns * rows, 12);
        const samples = [
            { title: __('Photo basics workbook', 'digicommerce'), price: '$19.00', line: __('Exercises on light and exposure, in one PDF.', 'digicommerce') },
            { title: __('Plugin license', 'digicommerce'), from: true, price: '$59.00', per: __('a year', 'digicommerce'), line: __('Updates and support for every site of the license.', 'digicommerce') },
            { title: __('Lightroom presets', 'digicommerce'), price: '$24.00', regular: '$32.00', line: __('Twelve presets for portraits and landscapes.', 'digicommerce') },
            { title: __('Video course', 'digicommerce'), price: '$39.00', line: __('An online course in 6 lessons with quizzes.', 'digicommerce') },
            { title: __('Icon set', 'digicommerce'), price: '$12.00', line: __('Four hundred icons in SVG and PNG.', 'digicommerce') },
            { title: __('Monthly templates', 'digicommerce'), price: '$9.00', per: __('a month', 'digicommerce'), line: __('New page templates every month.', 'digicommerce') }
        ];
        const products = [];
        for (let i = 0; i < productCount; i++) {
            products.push({ id: i + 1, ...samples[i % samples.length] });
        }
        return products;
    };

    const fakeProducts = generateFakeProducts();

    const renderProduct = (product) => (
        <li key={product.id}>
            <a className="dc-tile" href="#">
                {showImage && <span className="dc-tile-blank" aria-hidden="true" />}
                <div className="dc-tile-text">
                    {showTitle && <h2>{product.title}</h2>}
                    {showPrice && (
                        <p className="dc-tile-price">
                            {product.from && <span>{__('From', 'digicommerce')} </span>}
                            {product.regular && <s>{product.regular}</s>}
                            {product.price}
                            {product.per && <span> {product.per}</span>}
                        </p>
                    )}
                    <p className="dc-tile-line">{product.line}</p>
                </div>
            </a>
            {showButton && (
                <a className="dc-button-secondary dc-tile-button" href="#">{__('View product', 'digicommerce')}</a>
            )}
        </li>
    );

    const renderPagination = () => {
        if (!showPagination) {
            return null;
        }
        return (
            <nav className="dc-pages" aria-label={__('Pages of products', 'digicommerce')}>
                <ul>
                    <li><span className="current">1</span></li>
                    <li><a href="#">2</a></li>
                    <li><a href="#">{__('Next', 'digicommerce')}</a></li>
                </ul>
            </nav>
        );
    };

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Layout', 'digicommerce')} initialOpen={true}>
                    <div style={{ marginBottom: '1rem' }}>
                        <Notice status="warning" isDismissible={false}>
                            <p style={{ margin: 0 }}>{__('This block automatically displays products based on the current page context (archive, category, or tag).', 'digicommerce')}</p>
                        </Notice>
                    </div>

                    <RangeControl
                        label={__('Columns', 'digicommerce')}
                        value={columns}
                        onChange={(value) => setAttributes({ columns: value })}
                        min={1}
                        max={6}
                    />

                    <RangeControl
                        label={__('Rows', 'digicommerce')}
                        value={rows}
                        onChange={(value) => setAttributes({ rows: value })}
                        min={1}
                        max={10}
                        help={__('Rows of products on each page.', 'digicommerce')}
                    />
                </PanelBody>

                <PanelBody title={__('What each product shows', 'digicommerce')} initialOpen={false}>
                    <ToggleControl
                        label={__('Image', 'digicommerce')}
                        checked={showImage}
                        onChange={(value) => setAttributes({ showImage: value })}
						__nextHasNoMarginBottom={true}
                    />

                    <ToggleControl
                        label={__('Name', 'digicommerce')}
                        checked={showTitle}
                        onChange={(value) => setAttributes({ showTitle: value })}
						__nextHasNoMarginBottom={true}
                    />

                    <ToggleControl
                        label={__('Price', 'digicommerce')}
                        checked={showPrice}
                        onChange={(value) => setAttributes({ showPrice: value })}
						__nextHasNoMarginBottom={true}
                    />

                    <ToggleControl
                        label={__('View product button', 'digicommerce')}
                        checked={showButton}
                        onChange={(value) => setAttributes({ showButton: value })}
						__nextHasNoMarginBottom={true}
                    />

                    <ToggleControl
                        label={__('Page numbers under the grid', 'digicommerce')}
                        checked={showPagination}
                        onChange={(value) => setAttributes({ showPagination: value })}
						__nextHasNoMarginBottom={true}
                    />
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                <ul className={`dc-grid is-cols-${columns}`} style={{ '--dc-columns': columns }}>
                    {fakeProducts.map((product) => renderProduct(product))}
                </ul>
                {renderPagination()}
            </div>
        </>
    );
};

export default DigiCommerceProductsGridEdit;