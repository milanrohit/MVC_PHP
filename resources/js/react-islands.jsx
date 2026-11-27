import { createRoot } from 'react-dom/client';

// Each component is a separate chunk, loaded only when its island is on the page
const components = {
  Greeting: () => import('./react/Greeting.jsx'),
};

export function mountReactIslands() {
  document.querySelectorAll('[data-react]').forEach(async (el) => {
    const loader = components[el.dataset.react];
    if (!loader) return;

    const { default: Component } = await loader();
    const props = el.dataset.props ? JSON.parse(el.dataset.props) : {};
    createRoot(el).render(<Component {...props} />);
  });
}