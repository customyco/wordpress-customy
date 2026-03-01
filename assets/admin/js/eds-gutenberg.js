/**
 * Gutenberg Block Wrapper for EDS Components
 */
(function (wp, data) {
    if (!wp || !wp.blocks || !wp.serverSideRender) return;

    const { registerBlockType } = wp.blocks;
    const { createElement } = wp.element;
    const { SelectControl, PanelBody, TextControl, TextareaControl, ToggleControl } = wp.components;
    const { InspectorControls } = wp.blockEditor || wp.editor; // Fallback for older WP
    const ServerSideRender = wp.serverSideRender;

    registerBlockType('eds/component', {
        title: 'EDS Component (Dynamic)',
        icon: 'layout',
        category: 'design',
        attributes: {
            component_id: { type: 'string', default: '' },
            variables: { type: 'object', default: {} }
        },
        edit: function (props) {
            const { attributes, setAttributes } = props;
            const components = data.components || [];

            const options = [{ label: 'Selecciona un componente...', value: '' }];
            components.forEach(c => {
                options.push({ label: c.name || c.id, value: c.id });
            });

            // Find selected component schema
            const selectedComponent = components.find(c => c.id === attributes.component_id);
            const schema = selectedComponent ? (selectedComponent.schema || {}) : {};

            const updateVariable = (key, val) => {
                const newVariables = { ...attributes.variables };
                newVariables[key] = val;
                setAttributes({ variables: newVariables });
            };

            const controls = [];
            controls.push(
                createElement(SelectControl, {
                    key: 'component-selector',
                    label: 'Componente Base',
                    value: attributes.component_id,
                    options: options,
                    onChange: (val) => setAttributes({ component_id: val })
                })
            );

            if (Object.keys(schema).length > 0) {
                const schemaControls = Object.keys(schema).map(key => {
                    const fieldDef = schema[key];
                    if (!fieldDef || typeof fieldDef !== 'object') return null;

                    const type = fieldDef.type;
                    const val = attributes.variables[key] !== undefined ? attributes.variables[key] : (fieldDef.default || '');

                    if (type === 'boolean') {
                        return createElement(ToggleControl, {
                            key: key,
                            label: fieldDef.label || key,
                            checked: !!val,
                            onChange: (v) => updateVariable(key, v)
                        });
                    }

                    const FieldTypeCtrl = type === 'textarea' ? TextareaControl : TextControl;
                    return createElement(FieldTypeCtrl, {
                        key: key,
                        label: fieldDef.label || key,
                        value: val,
                        onChange: (v) => updateVariable(key, v)
                    });
                }).filter(Boolean);

                if (schemaControls.length > 0) {
                    controls.push(
                        createElement('div', { key: 'schema-fields', style: { marginTop: '20px', padding: '16px', background: '#f9fafb', borderRadius: '8px', border: '1px solid #e5e7eb' } },
                            createElement('h4', { style: { marginTop: 0, marginBottom: '12px', color: '#374151', fontSize: '13px' } }, 'Variables del Componente'),
                            schemaControls
                        )
                    );
                }
            }

            const inspectorControls = createElement(InspectorControls, null,
                createElement(PanelBody, { title: 'Elementor Design System', initialOpen: true }, controls)
            );

            // Interface Editor View
            if (!attributes.component_id) {
                return [
                    inspectorControls,
                    createElement('div', { key: 'placeholder', style: { padding: '30px', background: '#f3f4f6', border: '2px dashed #9ca3af', textAlign: 'center', borderRadius: '12px', color: '#4b5563', fontFamily: 'sans-serif' } },
                        createElement('div', { style: { fontSize: '24px', marginBottom: '8px' } }, '🧩'),
                        createElement('div', { style: { fontWeight: 'bold' } }, 'EDS Component'),
                        createElement('p', { style: { fontSize: '13px', margin: '4px 0 0 0' } }, 'Selecciona un componente en la barra lateral para renderizar.')
                    )
                ];
            }

            return [
                inspectorControls,
                createElement('div', { key: 'ssr-wrap', style: { position: 'relative' } },
                    createElement(ServerSideRender, {
                        block: 'eds/component',
                        attributes: attributes
                    })
                )
            ];
        },
        save: function () {
            // Blocks mapped to ServerSideRender always return null in save
            return null;
        }
    });

})(window.wp, window.edsGutenbergData || { components: [] });
