/**
 * Product Share Block Edit Component
 */

const { InspectorControls, useBlockProps } = wp.blockEditor;
const { 
    PanelBody, 
    ToggleControl,
    TextControl,
    CheckboxControl,
    Notice
} = wp.components;
const { __ } = wp.i18n;

const PLATFORM_OPTIONS = [
    { label: __('Facebook', 'digicommerce'), value: 'facebook' },
    { label: __('X', 'digicommerce'), value: 'twitter' },
    { label: __('Pinterest', 'digicommerce'), value: 'pinterest' },
    { label: __('LinkedIn', 'digicommerce'), value: 'linkedin' },
    { label: __('Email', 'digicommerce'), value: 'email' }
];

const DigiCommerceProductShareEdit = ({ attributes, setAttributes }) => {
    const { showTitle, title, platforms } = attributes;

    // WordPress automatically handles ALL styling including textAlign via useBlockProps
    const blockProps = useBlockProps({ className: 'dc' });

    const handlePlatformChange = (platform, checked) => {
        const newPlatforms = checked 
            ? [...platforms, platform]
            : platforms.filter(p => p !== platform);
        setAttributes({ platforms: newPlatforms });
    };

    const renderPreviewButtons = () => {
        const displayTitle = title || __('Share', 'digicommerce');
        return (
            <div {...blockProps}>
                <p className="dc-share">
                    {showTitle && <span>{displayTitle}</span>}
                    {platforms.map((platform) => (
                        <a key={platform} href="#" className={`share-link digicommerce-share-${platform}`} onClick={(e) => e.preventDefault()}>
                            {PLATFORM_OPTIONS.find((option) => option.value === platform)?.label}
                        </a>
                    ))}
                </p>
            </div>
        );
    };

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Settings', 'digicommerce')} initialOpen={true}>
					<div style={{ marginBottom: '1rem' }}>
						<Notice status="warning" isDismissible={false}>
							<p style={{ margin: 0 }}>{__('This is a preview. The actual product sharing will be functional on the frontend.', 'digicommerce')}</p>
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
                            onChange={(value) => setAttributes({ title: value })}
                            placeholder={__('Share', 'digicommerce')}
                        />
                    )}
                </PanelBody>

                <PanelBody title={__('Platforms', 'digicommerce')} initialOpen={false}>
                    {PLATFORM_OPTIONS.map(platform => (
                        <CheckboxControl
                            key={platform.value}
                            label={platform.label}
                            checked={platforms.includes(platform.value)}
                            onChange={(checked) => handlePlatformChange(platform.value, checked)}
                        />
                    ))}
                </PanelBody>
            </InspectorControls>

            {renderPreviewButtons()}
        </>
    );
};

export default DigiCommerceProductShareEdit;