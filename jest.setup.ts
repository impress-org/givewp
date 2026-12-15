// jsdom has no layout, so it has no observers either. DataViews needs this one to render.
class IntersectionObserverStub {
    observe() {}
    unobserve() {}
    disconnect() {}
}

(global as unknown as {IntersectionObserver: typeof IntersectionObserverStub}).IntersectionObserver = IntersectionObserverStub;
