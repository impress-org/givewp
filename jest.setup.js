// jsdom has no layout, so it has no observers either. DataViews needs this one to render.
global.IntersectionObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};
