// The automatic JSX runtime on top of WordPress's React. WordPress has its own
// `react-jsx-runtime` script only since 6.6; the plugin supports 6.5.
const React = window.React;

/**
 * Create an element from the arguments of jsx().
 *
 * @param {*}      type  Component or tag.
 * @param {Object} props Props, including children.
 * @param {*}      key   Key, when given.
 * @return {Object} React element.
 */
function createJsx(type, props, key) {
    return React.createElement(type, key === undefined ? props : { ...props, key });
}

/**
 * Create an element with a fixed list of children, from the arguments of
 * jsxs(). Passed one by one, so React does not ask for keys on them.
 *
 * @param {*}      type  Component or tag.
 * @param {Object} props Props; children is an array.
 * @param {*}      key   Key, when given.
 * @return {Object} React element.
 */
function createJsxWithChildren(type, props, key) {
    const { children, ...rest } = props;
    return React.createElement(type, key === undefined ? rest : { ...rest, key }, ...children);
}

exports.Fragment = React.Fragment;
exports.jsx = createJsx;
exports.jsxs = createJsxWithChildren;
